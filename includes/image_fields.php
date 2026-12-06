<?php
// The Image + thumbnail part of a form (horses, stables, handlers, pets, gallery pieces).
// Markup: pages/_image_fields.php. Browser side: static/js/cropper.js.
//
// Each picture (the main image, the optional custom thumbnail picture, a horse's base art) is either
// uploaded (a file here) or linked (its web address is stored, the file stays on the other site).
// The 600x840 thumbnail is always a file here, cut from whichever picture: for a link, the picture
// is downloaded once to cut it and then thrown away (includes/remote_images.php). It's made again
// only when its picture or crop changes.

const IMAGE_COLUMNS = ['image', 'image_url', 'thumb', 'thumb_source', 'thumb_source_url', 'thumb_crop'];

/**
 * Reads one picture's fields: {mode} ("upload" or "link"), the file input {file}, the link input
 * {url} and the checkbox {remove}. $savedFile / $savedUrl are what's stored now. Returns
 * ['file' => ?string, 'url' => ?string, 'new' => bool (a file was uploaded now), 'changed' => bool].
 * Throws with a message for the user (a new upload is deleted again by the caller).
 */
function read_picture(array $names, ?string $savedFile, ?string $savedUrl, string $label): array
{
    $keep = ['file' => $savedFile, 'url' => $savedFile ? null : $savedUrl, 'new' => false, 'changed' => false];
    $none = ['file' => null, 'url' => null, 'new' => false, 'changed' => (bool) ($savedFile || $savedUrl)];
    if (!empty($_POST[$names['remove']])) return $none;

    if (($_POST[$names['mode']] ?? '') === 'link') {
        $typed = trim((string) ($_POST[$names['url']] ?? ''));
        if ($typed === '') return $savedUrl && !$savedFile ? $none : $keep; // emptied the link: no picture
        [$url, $error] = parse_image_url($typed);
        if ($error) throw new RuntimeException("$label: $error");
        if ($url === $savedUrl && !$savedFile) return $keep;
        return ['file' => null, 'url' => $url, 'new' => false, 'changed' => true];
    }

    $file = save_character_image($_FILES[$names['file']] ?? [], $label);
    if ($file) return ['file' => $file, 'url' => null, 'new' => true, 'changed' => true];
    return $keep;
}

/**
 * Handles the posted image fields for a record whose stored values are $saved (IMAGE_COLUMNS;
 * all null for a new record). Returns [new values for IMAGE_COLUMNS, error messages]. If there are
 * errors, anything uploaded or generated here has already been removed again.
 */
function process_image_fields(array $saved): array
{
    $main = $custom = null;
    $newThumb = null;
    try {
        $main = read_picture(['mode' => 'image_mode', 'file' => 'image', 'url' => 'image_url', 'remove' => 'remove_image'],
            $saved['image'], $saved['image_url'] ?? null, 'The image');
        $custom = read_picture(['mode' => 'thumb_mode', 'file' => 'thumb_file', 'url' => 'thumb_url', 'remove' => 'remove_thumb_source'],
            $saved['thumb_source'], $saved['thumb_source_url'] ?? null, 'The thumbnail picture');
        $has = fn(array $p) => $p['file'] || $p['url'];
        $kind = fn(array $p) => $p['file'] ? 'new' : 'link';

        // What the thumbnail is cut from. Must match pickSource() in static/js/cropper.js.
        if ($custom['changed'] && $has($custom)) {
            [$from, $sourceKey] = [$custom, 'custom-' . $kind($custom)];
        } elseif ($main['changed']) {
            // A new (or removed) main image replaces the custom thumbnail picture.
            if ($custom['new']) delete_character_image($custom['file']);
            $custom = ['file' => null, 'url' => null, 'new' => false, 'changed' => true];
            [$from, $sourceKey] = $has($main) ? [$main, 'main-' . $kind($main)] : [null, null];
        } elseif ($has($custom)) {
            [$from, $sourceKey] = [$custom, 'existing-custom'];
        } else {
            [$from, $sourceKey] = $has($main) ? [$main, 'existing-main'] : [null, null];
        }

        // The picture the saved thumbnail was cut from, to tell whether it's still the same one.
        $pictureId = fn(?string $file, ?string $url) => $file ? "file:$file" : ($url ? "url:$url" : null);
        $savedFrom = $pictureId($saved['thumb_source'], $saved['thumb_source_url'] ?? null)
            ?? $pictureId($saved['image'], $saved['image_url'] ?? null);
        $sameSource = $from && $savedFrom === $pictureId($from['file'], $from['url']);
        $savedCrop = $sameSource && $saved['thumb_crop'] ? json_decode($saved['thumb_crop'], true) : null;

        // Use the posted crop only if the browser cropped the same picture we're cropping;
        // without JavaScript, keep the last crop when the picture hasn't changed.
        $crop = null;
        if ($sourceKey !== null && ($_POST['crop_source'] ?? '') === $sourceKey) {
            $crop = ['x' => $_POST['crop_x'] ?? 0, 'y' => $_POST['crop_y'] ?? 0, 'w' => $_POST['crop_w'] ?? 0, 'h' => $_POST['crop_h'] ?? 0];
        } elseif (str_starts_with((string) $sourceKey, 'existing-')) {
            $crop = $savedCrop;
        }

        $thumb = null;
        $thumbCrop = null;
        if ($from) {
            if ($saved['thumb'] && $savedCrop && crop_matches($crop ?? $savedCrop, $savedCrop)) {
                // Same picture, same crop: keep the thumbnail (and don't download a link again).
                [$thumb, $thumbCrop] = [$saved['thumb'], $saved['thumb_crop']];
            } else {
                try {
                    $path = $from['file'] ? UPLOAD_DIR . '/' . basename($from['file'])
                        : fetch_remote_image($from['url'], $from === $custom ? 'The thumbnail picture' : 'The image');
                    [$newThumb, $usedCrop] = make_thumbnail_from_path($path, $crop);
                    [$thumb, $thumbCrop] = [$newThumb, json_encode($usedCrop)];
                } catch (RuntimeException $ex) {
                    // A link that was already saved and stopped loading doesn't block saving the rest;
                    // the card keeps its old thumbnail, if it had one. A new link has to work.
                    if ($from['file'] || !$sameSource) throw $ex;
                    [$thumb, $thumbCrop] = [$saved['thumb'], $saved['thumb_crop']];
                }
            }
        }
    } catch (RuntimeException $ex) {
        array_map('delete_character_image', [($main['new'] ?? false) ? $main['file'] : null, ($custom['new'] ?? false) ? $custom['file'] : null, $newThumb]);
        return [null, [$ex->getMessage()]];
    }

    return [[
        'image' => $main['file'], 'image_url' => $main['url'],
        'thumb' => $thumb,
        'thumb_source' => $custom['file'], 'thumb_source_url' => $custom['url'],
        'thumb_crop' => $thumbCrop,
    ], []];
}

/** Whether two crop boxes are the same, give or take rounding in the browser. */
function crop_matches(array $a, array $b): bool
{
    foreach (['x', 'y', 'w', 'h'] as $k) {
        if (abs((float) ($a[$k] ?? 0) - (float) ($b[$k] ?? 0)) > 2) return false;
    }
    return true;
}

/** After the record is saved with $values: delete files it no longer uses. */
function cleanup_image_files(array $saved, array $values): void
{
    foreach (['image', 'thumb_source', 'thumb'] as $column) {
        if ($saved[$column] !== $values[$column]) delete_character_image($saved[$column]);
    }
}

/** When the record isn't saved after all: delete the files process_image_fields() just made. */
function discard_new_image_files(array $saved, array $values): void
{
    foreach (['image', 'thumb_source', 'thumb'] as $column) {
        if ($saved[$column] !== $values[$column]) delete_character_image($values[$column]);
    }
}

/** Deletes every image file a record uses (when the record itself is deleted). */
function delete_record_images(array $row): void
{
    foreach (['image', 'thumb', 'thumb_source'] as $column) {
        delete_character_image($row[$column] ?? null);
    }
}

/**
 * The Upload / Link choice for one picture: radio buttons, a file input, a link input with a
 * preview, and a Remove checkbox when something is saved. $f: mode, file, url, remove (field
 * names), label, remove_label, optional help (extra text under both inputs) and preview (false
 * when the cropper already shows the picture).
 * Browser side: the picture-input part of static/js/cropper.js.
 */
function picture_input(array $f, ?string $savedFile, ?string $savedUrl): string
{
    $posted = $_SERVER['REQUEST_METHOD'] === 'POST';
    $mode = $posted ? (($_POST[$f['mode']] ?? '') === 'link' ? 'link' : 'upload') : ($savedUrl && !$savedFile ? 'link' : 'upload');
    $url = $posted ? trim((string) ($_POST[$f['url']] ?? '')) : ($savedFile ? '' : (string) $savedUrl);
    $has = $savedFile || $savedUrl;
    $radio = fn(string $value, string $text) => '<label><input type="radio" name="' . e($f['mode']) . '" value="' . $value . '"'
        . ($mode === $value ? ' checked' : '') . ' /> ' . $text . '</label>';
    $help = isset($f['help']) ? ' ' . $f['help'] : '';

    $html = '<div class="picture-input" data-picture-input>';
    $html .= '<div class="image-mode mb-2" role="radiogroup" aria-label="' . e($f['label']) . ' source">'
        . $radio('upload', 'Upload a file') . $radio('link', 'Link to an image') . '</div>';
    $html .= '<div data-source-panel="upload"' . ($mode === 'upload' ? '' : ' hidden') . '>'
        . '<input class="form-control" type="file" id="' . e($f['file']) . '" name="' . e($f['file']) . '" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="' . e($f['label']) . ' file" />'
        . '<div class="form-text">JPG, PNG, WebP or GIF, up to 5 MB.' . ($has ? ' Choosing a file replaces the current picture.' : '') . $help . '</div></div>';
    $html .= '<div data-source-panel="link"' . ($mode === 'link' ? '' : ' hidden') . '>'
        . '<input class="form-control" id="' . e($f['url']) . '" name="' . e($f['url']) . '" value="' . e($url) . '" maxlength="' . IMAGE_URL_MAX . '" placeholder="https://…/picture.png" inputmode="url" aria-label="' . e($f['label']) . ' link" />'
        . '<div class="form-text">A direct link to the picture file (right-click it, then Copy image address). It\'s shown from that site and not stored here, so it takes up no space; if it\'s taken down there, it disappears here too.' . $help . '</div>'
        . (($f['preview'] ?? true) ? '<div class="link-preview mt-2" hidden><img alt="Preview of the linked picture" referrerpolicy="no-referrer" /></div>' : '') . '</div>';
    if ($has) {
        $html .= '<div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="' . e($f['remove']) . '" name="' . e($f['remove']) . '" value="1"'
            . (!empty($_POST[$f['remove']]) ? ' checked' : '') . ' />'
            . '<label class="form-check-label" for="' . e($f['remove']) . '">' . e($f['remove_label']) . '</label></div>';
    }
    return $html . '</div>';
}
