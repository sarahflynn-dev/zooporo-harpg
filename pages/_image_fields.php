<?php
// Image + thumbnail cropper fields. Expects $saved (the stored record, or nulls for a new one).
// The form needs enctype="multipart/form-data"; handled by process_image_fields().
// Each picture can be uploaded or linked (picture_input()); the thumbnail is cut from either.
$savedImageUrl = $saved['image_url'] ?? null;
$savedThumbUrl = $saved['thumb_source_url'] ?? null;
?>
<div class="caps form-label">Image</div>
<input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>" />
<?= picture_input(['mode' => 'image_mode', 'file' => 'image', 'url' => 'image_url', 'remove' => 'remove_image',
    'label' => 'Image', 'remove_label' => 'Remove the image and thumbnail', 'help' => $imageHelp ?? null, 'preview' => false], $saved['image'], $savedImageUrl) ?>

<div class="cropper mt-3" data-cropper
	data-image="<?= e(picture_src($saved['image'], $savedImageUrl) ?? '') ?>"
	data-image-file="<?= $saved['image'] ? '1' : '' ?>"
	data-custom="<?= e(picture_src($saved['thumb_source'], $savedThumbUrl) ?? '') ?>"
	data-custom-file="<?= $saved['thumb_source'] ? '1' : '' ?>"
	data-crop="<?= e($saved['thumb_crop'] ?? '') ?>"
	data-ratio="<?= THUMB_WIDTH / THUMB_HEIGHT ?>">
	<div class="caps form-label">Thumbnail <span class="crop-size"><?= THUMB_WIDTH ?> × <?= THUMB_HEIGHT ?></span></div>
	<div class="crop-frame" tabindex="0" role="application" aria-label="Thumbnail crop. Drag or use the arrow keys to move the picture; use the zoom slider to resize it.">
		<img alt="" draggable="false" referrerpolicy="no-referrer" />
		<div class="crop-arch" aria-hidden="true"></div>
	</div>
	<p class="crop-empty form-text">Choose or link an image to set up its thumbnail.</p>
	<div class="crop-controls">
		<label class="caps" for="crop_zoom">Zoom</label>
		<input type="range" class="form-range" id="crop_zoom" min="1" max="4" step="0.01" value="1" />
		<button type="button" class="btn-site btn-sm btn-ghost crop-reset">Reset</button>
	</div>
	<div class="form-text crop-help">Drag the picture to choose what shows. The arch shows how it appears on cards. The thumbnail is saved here even for a linked image.</div>
	<input type="hidden" name="crop_x" /><input type="hidden" name="crop_y" />
	<input type="hidden" name="crop_w" /><input type="hidden" name="crop_h" />
	<input type="hidden" name="crop_source" />
</div>

<details class="custom-thumb mt-3" <?= $saved['thumb_source'] || $savedThumbUrl ? 'open' : '' ?>>
	<summary class="caps">Custom Thumbnail</summary>
	<div class="form-text mb-2">Optional. A different picture to cut the thumbnail from; the main image stays as it is.</div>
	<?= picture_input(['mode' => 'thumb_mode', 'file' => 'thumb_file', 'url' => 'thumb_url', 'remove' => 'remove_thumb_source',
	    'label' => 'Custom thumbnail', 'remove_label' => 'Stop using the custom picture (crop the main image instead)', 'preview' => false], $saved['thumb_source'], $savedThumbUrl) ?>
</details>
<script src="<?= asset('/static/js/cropper.js') ?>" defer></script>
