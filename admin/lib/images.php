<?php
// Turns an uploaded camera original into high-quality web versions.
// Imagick when available (keeps the colour profile), GD as a fallback.
require_once __DIR__ . '/store.php';

const IMAGES_SIZES = [3200, 1600];      // long edge in px; never upscaled
const IMAGES_QUALITY = 90;
const IMAGES_MEMORY = 256 * 1024 * 1024; // above this Imagick spills to disk instead of failing

class UploadError extends Exception {}

function images_engine(): string { return class_exists('Imagick') ? 'imagick' : 'gd'; }

function images_layout(int $w, int $h): string {
    if ($h / max(1, $w) > 1.2) return 'tall';
    if ($w / max(1, $h) > 1.8) return 'wide';
    return '';
}

/**
 * $src is the stored original. Writes photos/<hash>-1600.jpg and -3200.jpg.
 * @return array{image:string,imageLarge:string,width:int,height:int,layout:string}
 */
function images_process(string $src, string $hash): array {
    $outputs = [];
    foreach (IMAGES_SIZES as $size) $outputs[$size] = images_out($hash, $size);
    $dims = images_make($src, $outputs);
    return images_result($hash, $dims['width'], $dims['height']);
}

function images_out(string $hash, int $size): string { return store_dir() . "/photos/$hash-$size.jpg"; }

function images_result(string $hash, int $w, int $h): array {
    return [
        'image' => "photo.php?f=$hash-1600.jpg",
        'imageLarge' => "photo.php?f=$hash-3200.jpg",
        'width' => $w, 'height' => $h, 'layout' => images_layout($w, $h),
    ];
}

/**
 * Turn $src into JPEGs, one per entry of $outputs (long edge in px => path), never upscaled.
 * Keeps the colour profile, drops GPS and camera data. Returns the original's size (after rotation).
 * @return array{width:int,height:int}
 */
function images_make(string $src, array $outputs, int $quality = IMAGES_QUALITY): array {
    krsort($outputs);                               // largest first: each size is made from the previous one
    return images_engine() === 'imagick' ? images_make_imagick($src, $outputs, $quality) : images_make_gd($src, $outputs, $quality);
}

function images_make_imagick(string $src, array $outputs, int $quality): array {
    try {
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, IMAGES_MEMORY);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, IMAGES_MEMORY * 2);
        $im = new Imagick();
        $im->readImage($src . '[0]');            // first frame only
    } catch (Throwable $e) {
        throw new UploadError('Formato não suportado.', 422);
    }
    try {
        images_auto_orient($im);
        if ($im->getImageColorspace() === Imagick::COLORSPACE_CMYK) $im->transformImageColorspace(Imagick::COLORSPACE_SRGB);
        if ($im->getImageAlphaChannel()) {          // PNG/WebP with transparency: flatten on white
            $im->setImageBackgroundColor('white');
            $im = $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        }
        $icc = null;
        try { $icc = $im->getImageProfile('icc'); } catch (Throwable $e) { /* none */ }
        $im->stripImage();                          // GPS, serial numbers, thumbnails…
        if ($icc) $im->profileImage('icc', $icc);   // …but keep the colours exactly
        $im->setImageDepth(8);
        $w = $im->getImageWidth();
        $h = $im->getImageHeight();

        foreach ($outputs as $size => $path) {
            $long = max($im->getImageWidth(), $im->getImageHeight());
            if ($long > $size) {
                $scale = $size / $long;
                $im->resizeImage((int)round($im->getImageWidth() * $scale), (int)round($im->getImageHeight() * $scale), Imagick::FILTER_LANCZOS, 1);
            }
            $im->setImageFormat('jpeg');
            $im->setImageCompression(Imagick::COMPRESSION_JPEG);
            $im->setImageCompressionQuality($quality);
            $im->setSamplingFactors(['1x1', '1x1', '1x1']);
            $im->setInterlaceScheme(Imagick::INTERLACE_JPEG);
            $im->writeImage($path);
        }
        $im->clear();
        return ['width' => $w, 'height' => $h];
    } catch (UploadError $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('Painel images: ' . $e->getMessage());
        throw new UploadError('Não foi possível processar a fotografia.', 422);
    }
}

function images_auto_orient(Imagick $im): void {
    if (method_exists($im, 'autoOrient')) { $im->autoOrient(); return; }
    switch ($im->getImageOrientation()) {
        case Imagick::ORIENTATION_BOTTOMRIGHT: $im->rotateImage('#000', 180); break;
        case Imagick::ORIENTATION_RIGHTTOP: $im->rotateImage('#000', 90); break;
        case Imagick::ORIENTATION_LEFTBOTTOM: $im->rotateImage('#000', -90); break;
        case Imagick::ORIENTATION_TOPRIGHT: $im->flopImage(); break;
        case Imagick::ORIENTATION_BOTTOMLEFT: $im->flipImage(); break;
        case Imagick::ORIENTATION_LEFTTOP: $im->transposeImage(); break;
        case Imagick::ORIENTATION_RIGHTBOTTOM: $im->transverseImage(); break;
    }
    $im->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
}

function images_make_gd(string $src, array $outputs, int $quality): array {
    $img = @imagecreatefromstring((string)file_get_contents($src));
    if (!$img) throw new UploadError('Formato não suportado.', 422);
    $exif = function_exists('exif_read_data') ? @exif_read_data($src) : [];
    $rot = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
    if ($rot) $img = imagerotate($img, $rot, 0);
    $w = imagesx($img); $h = imagesy($img);
    foreach ($outputs as $size => $path) {
        $scale = min(1, $size / max($w, $h));
        $out = $scale < 1 ? imagescale($img, (int)round($w * $scale), (int)round($h * $scale), IMG_BICUBIC) : $img;
        imageinterlace($out, true);
        imagejpeg($out, $path, $quality);
    }
    return ['width' => $w, 'height' => $h];
}
