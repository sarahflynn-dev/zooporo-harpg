<?php
// Image + thumbnail cropper fields. Expects $saved (the stored record, or nulls for a new one).
// The form needs enctype="multipart/form-data"; handled by process_image_fields().
?>
<label class="caps form-label" for="image">Image</label>
<input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>" />
<input class="form-control" type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp,image/gif" />
<div class="form-text mb-2">JPG, PNG, WebP or GIF, up to 5 MB.<?= $saved['image'] ? ' Choosing a file replaces the current image.' : '' ?></div>
<?php if ($saved['image']): ?>
	<div class="form-check mb-3">
		<input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1" />
		<label class="form-check-label" for="remove_image">Remove the image and thumbnail</label>
	</div>
<?php endif ?>

<div class="cropper" data-cropper
	data-image="<?= e(character_image_url($saved['image']) ?? '') ?>"
	data-custom="<?= e(character_image_url($saved['thumb_source']) ?? '') ?>"
	data-crop="<?= e($saved['thumb_crop'] ?? '') ?>"
	data-ratio="<?= THUMB_WIDTH / THUMB_HEIGHT ?>">
	<div class="caps form-label">Thumbnail <span class="crop-size"><?= THUMB_WIDTH ?> × <?= THUMB_HEIGHT ?></span></div>
	<div class="crop-frame" tabindex="0" role="application" aria-label="Thumbnail crop. Drag or use the arrow keys to move the picture; use the zoom slider to resize it.">
		<img alt="" draggable="false" />
		<div class="crop-arch" aria-hidden="true"></div>
	</div>
	<p class="crop-empty form-text">Choose an image to set up its thumbnail.</p>
	<div class="crop-controls">
		<label class="caps" for="crop_zoom">Zoom</label>
		<input type="range" class="form-range" id="crop_zoom" min="1" max="4" step="0.01" value="1" />
		<button type="button" class="btn-site btn-sm btn-ghost crop-reset">Reset</button>
	</div>
	<div class="form-text crop-help">Drag the picture to choose what shows. The arch shows how it appears on cards.</div>
	<input type="hidden" name="crop_x" /><input type="hidden" name="crop_y" />
	<input type="hidden" name="crop_w" /><input type="hidden" name="crop_h" />
	<input type="hidden" name="crop_source" />
</div>

<details class="custom-thumb mt-3" <?= $saved['thumb_source'] ? 'open' : '' ?>>
	<summary class="caps">Custom Thumbnail</summary>
	<input class="form-control mt-2" type="file" id="thumb_file" name="thumb_file" accept="image/jpeg,image/png,image/webp,image/gif" />
	<div class="form-text">Optional. It's cropped the same way; the main image stays as it is.</div>
	<?php if ($saved['thumb_source']): ?>
		<div class="form-check mt-2">
			<input class="form-check-input" type="checkbox" id="remove_thumb_source" name="remove_thumb_source" value="1" />
			<label class="form-check-label" for="remove_thumb_source">Stop using the custom picture (crop the main image instead)</label>
		</div>
	<?php endif ?>
</details>
<script src="<?= asset('/static/js/cropper.js') ?>" defer></script>
