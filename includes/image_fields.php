<?php
// The Image + thumbnail part of a form (horses, stables, handlers, pets).
// Markup: pages/_image_fields.php. Browser side: static/js/cropper.js.
// Every save regenerates the 600x840 thumbnail from the chosen crop, so it is replaced whenever the
// record is updated, a custom thumbnail picture is uploaded, or it is re-cropped.

const IMAGE_COLUMNS = ['image', 'thumb', 'thumb_source', 'thumb_crop'];

/**
 * Handles the posted image fields for a record whose stored values are $saved
 * (image, thumb, thumb_source, thumb_crop; all null for a new record).
 * Returns [new values for those four columns, error messages]. If there are errors, anything
 * uploaded or generated here has already been removed again.
 */
function process_image_fields(array $saved): array
{
    $newImage = $newCustom = $newThumb = null;
    try {
        $newImage = save_character_image($_FILES['image'] ?? []);
        $newCustom = save_character_image($_FILES['thumb_file'] ?? [], 'The thumbnail image');

        $removeImage = !empty($_POST['remove_image']);
        $removeCustom = !empty($_POST['remove_thumb_source']);
        $image = $newImage ?? ($removeImage ? null : $saved['image']);

        // What the thumbnail is cropped from. Must match pickSource() in static/js/cropper.js.
        if ($newCustom) {
            [$thumbSource, $sourceKey] = [$newCustom, 'custom-new'];
        } elseif ($newImage) {
            [$thumbSource, $sourceKey] = [null, 'main-new']; // a new main image replaces a custom thumbnail
        } elseif ($removeImage) {
            [$thumbSource, $sourceKey] = [null, null];
        } elseif ($saved['thumb_source'] && !$removeCustom) {
            [$thumbSource, $sourceKey] = [$saved['thumb_source'], 'existing-custom'];
        } else {
            [$thumbSource, $sourceKey] = [null, $image ? 'existing-main' : null];
        }
        $cropFrom = $thumbSource ?? $image;

        // Use the posted crop only if the browser cropped the same picture we're cropping;
        // without JavaScript, keep the last crop when the picture hasn't changed.
        $crop = null;
        if ($sourceKey !== null && ($_POST['crop_source'] ?? '') === $sourceKey) {
            $crop = ['x' => $_POST['crop_x'] ?? 0, 'y' => $_POST['crop_y'] ?? 0, 'w' => $_POST['crop_w'] ?? 0, 'h' => $_POST['crop_h'] ?? 0];
        } elseif (in_array($sourceKey, ['existing-main', 'existing-custom'], true) && $saved['thumb_crop']
            && $cropFrom === ($saved['thumb_source'] ?? $saved['image'])) {
            $crop = json_decode($saved['thumb_crop'], true);
        }

        $thumbCrop = null;
        if ($cropFrom) {
            [$newThumb, $usedCrop] = make_thumbnail($cropFrom, $crop);
            $thumbCrop = json_encode($usedCrop);
        }
    } catch (RuntimeException $ex) {
        array_map('delete_character_image', [$newImage, $newCustom, $newThumb]);
        return [null, [$ex->getMessage()]];
    }

    return [['image' => $image, 'thumb' => $newThumb, 'thumb_source' => $thumbSource, 'thumb_crop' => $thumbCrop], []];
}

/** After the record is saved with $values: delete files it no longer uses. The old thumbnail is always replaced. */
function cleanup_image_files(array $saved, array $values): void
{
    if ($saved['image'] !== $values['image']) delete_character_image($saved['image']);
    if ($saved['thumb_source'] !== $values['thumb_source']) delete_character_image($saved['thumb_source']);
    if ($saved['thumb'] !== $values['thumb']) delete_character_image($saved['thumb']);
}

/** Deletes every image file a record uses (when the record itself is deleted). */
function delete_record_images(array $row): void
{
    foreach (['image', 'thumb', 'thumb_source'] as $column) {
        delete_character_image($row[$column] ?? null);
    }
}
