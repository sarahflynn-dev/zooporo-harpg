<?php
// Admin-only: the page background around the paper frame: the theme's default, a solid color,
// a two-color gradient, or an image (uploaded or linked). Applied by site_background_css().
require_admin();

$s = [
    'type' => setting('bg_type', 'default'),
    'color' => setting('bg_color', '#2B2F1E'),
    'color2' => setting('bg_color2', '#424F34'),
    'direction' => setting('bg_direction', 'to bottom'),
    'image' => setting('bg_image'),
    'url' => setting('bg_image_url'),
    'fit' => setting('bg_fit', 'cover'),
    'fixed' => (bool) setting('bg_fixed'),
];
$mode = $s['url'] && !$s['image'] ? 'link' : 'upload';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (!empty($_POST['reset'])) {
        save_settings(array_fill_keys(['bg_type', 'bg_color', 'bg_color2', 'bg_direction', 'bg_image', 'bg_image_url', 'bg_fit', 'bg_fixed'], null));
        delete_character_image($s['image']);
        flash('The background is back to the theme default.');
        redirect('/admin/background');
    }

    $type = in_array($_POST['type'] ?? '', ['default', 'color', 'gradient', 'image'], true) ? $_POST['type'] : 'default';
    $color = (string) ($_POST['color'] ?? '');
    $color2 = (string) ($_POST['color2'] ?? '');
    if (in_array($type, ['color', 'gradient', 'image'], true) && !valid_hex_color($color)) $errors[] = 'Choose a valid color.';
    if ($type === 'gradient' && !valid_hex_color($color2)) $errors[] = 'Choose a valid second color.';
    $direction = isset(BG_DIRECTIONS[$_POST['direction'] ?? '']) ? $_POST['direction'] : 'to bottom';
    $fit = isset(BG_FITS[$_POST['fit'] ?? '']) ? $_POST['fit'] : 'cover';
    $fixed = !empty($_POST['fixed']);
    $mode = ($_POST['image_mode'] ?? '') === 'link' ? 'link' : 'upload';

    $new = ['bg_type' => $type, 'bg_direction' => $direction, 'bg_fit' => $fit, 'bg_fixed' => $fixed ? '1' : null];
    if (valid_hex_color($color)) $new['bg_color'] = strtoupper($color);
    if (valid_hex_color($color2)) $new['bg_color2'] = strtoupper($color2);

    $newFile = null;
    if ($type === 'image' && !$errors) {
        if ($mode === 'link') {
            [$url, $urlError] = parse_image_url((string) ($_POST['image_url'] ?? ''));
            if ($urlError) $errors[] = $urlError;
            else $new += ['bg_image_url' => $url, 'bg_image' => null];
        } else {
            try {
                $newFile = save_character_image($_FILES['image'] ?? [], 'The background image');
            } catch (RuntimeException $ex) {
                $errors[] = $ex->getMessage();
            }
            if ($newFile) $new += ['bg_image' => $newFile, 'bg_image_url' => null];
            elseif (!$errors && !$s['image']) $errors[] = 'Choose an image to upload, or switch to linking one.';
        }
    }

    if (!$errors) {
        save_settings($new);
        // A new upload or a link replaces the old uploaded file.
        if (array_key_exists('bg_image', $new) && $s['image'] && $new['bg_image'] !== $s['image']) {
            delete_character_image($s['image']);
        }
        flash('The background was saved.');
        redirect('/admin/background');
    }
    $s = array_merge($s, ['type' => $type, 'color' => $color, 'color2' => $color2, 'direction' => $direction, 'fit' => $fit, 'fixed' => $fixed]);
    if ($mode === 'link') $s['url'] = trim((string) ($_POST['image_url'] ?? ''));
}

$currentImage = $s['image'] ? character_image_url($s['image']) : $s['url'];
$pageTitle = 'Background';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<p class="mb-4">The backdrop around the cream page, visible at the sides on wider screens.</p>

	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>

	<form method="post" enctype="multipart/form-data" class="form-card bg-form" data-image-mode-form data-bg-form>
		<?= csrf_field() ?>
		<div class="row g-5">
			<div class="col-lg-7">
				<div class="caps form-label">Style</div>
				<div class="image-mode bg-types mb-4" role="radiogroup" aria-label="Background style">
					<?php foreach (['default' => 'Theme default', 'color' => 'Solid color', 'gradient' => 'Gradient', 'image' => 'Image'] as $key => $label): ?>
						<label><input type="radio" name="type" value="<?= $key ?>" <?= $s['type'] === $key ? 'checked' : '' ?> /> <?= $label ?></label>
					<?php endforeach ?>
				</div>

				<div class="bg-panel" data-bg-panel="color gradient image">
					<div class="d-flex flex-wrap gap-4 mb-4">
						<div>
							<label class="caps form-label" for="color"><span data-bg-only="color">Color</span><span data-bg-only="gradient">First color</span><span data-bg-only="image">Color behind the image</span></label>
							<input class="form-control form-control-color" type="color" id="color" name="color" value="<?= e(valid_hex_color($s['color']) ? $s['color'] : '#2B2F1E') ?>" />
						</div>
						<div data-bg-only="gradient">
							<label class="caps form-label" for="color2">Second color</label>
							<input class="form-control form-control-color" type="color" id="color2" name="color2" value="<?= e(valid_hex_color($s['color2']) ? $s['color2'] : '#424F34') ?>" />
						</div>
						<div data-bg-only="gradient">
							<label class="caps form-label" for="direction">Direction</label>
							<select class="form-select" id="direction" name="direction">
								<?php foreach (BG_DIRECTIONS as $key => $label): ?>
									<option value="<?= $key ?>" <?= $s['direction'] === $key ? 'selected' : '' ?>><?= $label ?></option>
								<?php endforeach ?>
							</select>
						</div>
					</div>
				</div>

				<div class="bg-panel" data-bg-panel="image">
					<div class="image-mode mb-3" role="radiogroup" aria-label="Image source">
						<label><input type="radio" name="image_mode" value="upload" <?= $mode === 'upload' ? 'checked' : '' ?> /> Upload a file</label>
						<label><input type="radio" name="image_mode" value="link" <?= $mode === 'link' ? 'checked' : '' ?> /> Link to an image</label>
					</div>
					<div data-mode-panel="upload" <?= $mode === 'upload' ? '' : 'hidden' ?>>
						<input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>" />
						<input class="form-control" type="file" id="bg-file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Background image" />
						<div class="form-text">JPG, PNG, WebP or GIF, up to 5 MB.<?= $s['image'] ? ' Leave empty to keep the current image.' : '' ?></div>
					</div>
					<div data-mode-panel="link" <?= $mode === 'link' ? '' : 'hidden' ?>>
						<input class="form-control" id="image_url" name="image_url" value="<?= e($s['url'] ?? '') ?>" maxlength="<?= IMAGE_URL_MAX ?>" placeholder="https://…/background.jpg" inputmode="url" aria-label="Image link" />
						<div class="form-text">A direct link to the picture file.</div>
						<div class="link-preview mt-3" hidden><img alt="Preview of the linked image" referrerpolicy="no-referrer" /></div>
					</div>
					<div class="d-flex flex-wrap gap-4 mt-4 align-items-end">
						<div>
							<label class="caps form-label" for="fit">Fit</label>
							<select class="form-select" id="fit" name="fit">
								<?php foreach (BG_FITS as $key => $label): ?>
									<option value="<?= $key ?>" <?= $s['fit'] === $key ? 'selected' : '' ?>><?= $label ?></option>
								<?php endforeach ?>
							</select>
						</div>
						<div class="form-check mb-2">
							<input class="form-check-input" type="checkbox" id="fixed" name="fixed" value="1" <?= $s['fixed'] ? 'checked' : '' ?> />
							<label class="form-check-label" for="fixed">Stay still while the page scrolls</label>
						</div>
					</div>
				</div>
			</div>

			<div class="col-lg-5">
				<div class="caps form-label">Preview</div>
				<div class="bg-preview" data-bg-preview data-image="<?= e($currentImage ?? '') ?>"><div class="bg-preview-paper"></div></div>
			</div>
		</div>

		<div class="d-flex flex-wrap gap-3 mt-4">
			<button class="btn-site" type="submit">Save background</button>
			<button class="btn-site btn-ghost" type="submit" name="reset" value="1" formnovalidate onclick="return confirm('Go back to the theme default background?')">Reset to default</button>
		</div>
	</form>
</section>
<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
<script src="<?= asset('/static/js/background-form.js') ?>" defer></script>
