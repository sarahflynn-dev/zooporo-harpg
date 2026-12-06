<?php
// Horse images: uploads are saved under uploads/horses/ with random names, and each horse gets a
// generated thumbnail ("t-<random>.jpg", THUMB_WIDTH x THUMB_HEIGHT) cropped from its image.

const UPLOAD_DIR = __DIR__ . '/../uploads/horses';
const UPLOAD_URL = '/uploads/horses';
const UPLOAD_MAX_BYTES = 5 * 1024 * 1024;
const UPLOAD_MAX_PIXELS = 40_000_000; // keeps GD within memory_limit when cropping
const UPLOAD_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png'  => 'png',
    'image/webp' => 'webp',
    'image/gif'  => 'gif',
];

// Thumbnail size: matches the 600x840 (5:7) artwork cards used across the site.
const THUMB_WIDTH = 600;
const THUMB_HEIGHT = 840;

/**
 * Returns the stored file name, null if no file was chosen, or throws with a message for the user.
 */
function save_character_image(array $file, string $label = 'The image'): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || $file['size'] > UPLOAD_MAX_BYTES) {
        throw new RuntimeException("$label must be 5 MB or smaller.");
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException("$label upload failed. Please try again.");
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = UPLOAD_TYPES[$mime] ?? null;
    $size = $ext ? getimagesize($file['tmp_name']) : false;
    if ($size === false) {
        throw new RuntimeException("$label must be a JPG, PNG, WebP or GIF.");
    }
    if ($size[0] * $size[1] > UPLOAD_MAX_PIXELS) {
        throw new RuntimeException("$label is too large; keep it under 40 megapixels.");
    }

    ensure_upload_dir();
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $name)) {
        throw new RuntimeException("$label could not be saved.");
    }
    return $name;
}

/**
 * Crops $sourceName to THUMB_WIDTH x THUMB_HEIGHT and saves it as a new JPEG.
 * $crop is ['x','y','w','h'] in the source's pixels (as the browser shows it, i.e. after EXIF
 * rotation). A missing or unusable crop falls back to a centered crop.
 * Returns [new file name, the crop actually used].
 */
function make_thumbnail(string $sourceName, ?array $crop): array
{
    return make_thumbnail_from_path(UPLOAD_DIR . '/' . basename($sourceName), $crop);
}

/** make_thumbnail() for any image file, e.g. a linked image downloaded by fetch_remote_image(). */
function make_thumbnail_from_path(string $path, ?array $crop): array
{
    $src = @imagecreatefromstring((string) file_get_contents($path));
    if (!$src) {
        throw new RuntimeException('The image could not be read to make a thumbnail.');
    }
    $src = apply_exif_orientation($src, $path);
    $sw = imagesx($src);
    $sh = imagesy($src);
    $crop = normalize_crop($crop, $sw, $sh);

    $dst = imagecreatetruecolor(THUMB_WIDTH, THUMB_HEIGHT);
    // Transparent areas (PNG/WebP/GIF) get the site's paper color instead of black.
    imagefill($dst, 0, 0, imagecolorallocate($dst, 0xE8, 0xE3, 0xD6));
    imagecopyresampled($dst, $src, 0, 0, $crop['x'], $crop['y'], THUMB_WIDTH, THUMB_HEIGHT, $crop['w'], $crop['h']);

    ensure_upload_dir();
    $name = 't-' . bin2hex(random_bytes(16)) . '.jpg';
    if (!imagejpeg($dst, UPLOAD_DIR . '/' . $name, 86)) {
        throw new RuntimeException('The thumbnail could not be saved.');
    }
    return [$name, $crop];
}

/** Clamps a crop box to the image and to the 5:7 shape; centers a default one if needed. */
function normalize_crop(?array $crop, int $sw, int $sh): array
{
    $ratio = THUMB_WIDTH / THUMB_HEIGHT;
    // The largest 5:7 box that fits, centered.
    $fullW = min($sw, $sh * $ratio);
    $default = ['w' => $fullW, 'h' => $fullW / $ratio];
    $default['x'] = ($sw - $default['w']) / 2;
    $default['y'] = ($sh - $default['h']) / 2;

    $w = (float) ($crop['w'] ?? 0);
    if ($w < 10) {
        $box = $default;
    } else {
        $w = min($w, $fullW);
        $h = $w / $ratio;
        $box = [
            'x' => max(0, min((float) ($crop['x'] ?? 0), $sw - $w)),
            'y' => max(0, min((float) ($crop['y'] ?? 0), $sh - $h)),
            'w' => $w,
            'h' => $h,
        ];
    }
    return array_map(fn($v) => (int) round($v), $box);
}

/** Rotates/flips JPEGs so they match how the browser displays them. */
function apply_exif_orientation(GdImage $img, string $path): GdImage
{
    if (!function_exists('exif_read_data') || exif_imagetype($path) !== IMAGETYPE_JPEG) {
        return $img;
    }
    $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
    if (in_array($orientation, [2, 4, 5, 7], true)) {
        imageflip($img, IMG_FLIP_HORIZONTAL);
    }
    // imagerotate() turns counter-clockwise for positive angles.
    return match ($orientation) {
        3, 4 => imagerotate($img, 180, 0),
        6, 7 => imagerotate($img, -90, 0),
        5, 8 => imagerotate($img, 90, 0),
        default => $img,
    };
}

function ensure_upload_dir(): void
{
    if (!is_dir(UPLOAD_DIR)) {
        mkdir(UPLOAD_DIR, 0775, true);
    }
}

function delete_character_image(?string $name): void
{
    // basename() guards against anything but a plain file name reaching unlink().
    if ($name && is_file($path = UPLOAD_DIR . '/' . basename($name))) {
        unlink($path);
    }
}

function character_image_url(?string $name): ?string
{
    return $name ? UPLOAD_URL . '/' . rawurlencode($name) : null;
}

/** The card image for a row: its thumbnail, or else its full image (uploaded or linked) for rows saved before thumbnails. */
function character_thumb_url(array $horse): ?string
{
    return character_image_url($horse['thumb'] ?? null) ?? character_image_url($horse['image'] ?? null) ?? (($horse['image_url'] ?? null) ?: null);
}
