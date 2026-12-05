<?php
// Admin-only: the full-width banner above the navbar. Its height follows the image's shape.
// Settings: banner_image (uploaded file) or banner_url (linked image), banner_width/banner_height
// (uploads only, so the page can reserve space), banner_alt, banner_scope (all|home).
require_admin();

$current = [
    'image' => setting('banner_image'),
    'url' => setting('banner_url'),
    'alt' => setting('banner_alt', ''),
    'scope' => setting('banner_scope', 'all'),
];
$mode = $current['url'] ? 'link' : 'upload';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $alt = mb_substr(trim((string) ($_POST['alt'] ?? '')), 0, 200);
    $scope = ($_POST['scope'] ?? '') === 'home' ? 'home' : 'all';
    $mode = ($_POST['image_mode'] ?? '') === 'link' ? 'link' : 'upload';

    if (!empty($_POST['remove'])) {
        save_settings(['banner_image' => null, 'banner_url' => null, 'banner_width' => null, 'banner_height' => null]);
        delete_character_image($current['image']);
        flash('The banner was removed.');
        redirect('/admin/banner');
    }

    $new = ['banner_alt' => $alt, 'banner_scope' => $scope];
    $newFile = null;
    if ($mode === 'link') {
        [$url, $urlError] = parse_image_url((string) ($_POST['image_url'] ?? ''));
        if ($urlError) {
            $errors[] = $urlError;
        } else {
            $new += ['banner_url' => $url, 'banner_image' => null, 'banner_width' => null, 'banner_height' => null];
        }
    } else {
        try {
            $newFile = save_character_image($_FILES['image'] ?? [], 'The banner');
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
        if ($newFile) {
            [$width, $height] = getimagesize(UPLOAD_DIR . '/' . $newFile);
            $new += ['banner_image' => $newFile, 'banner_url' => null, 'banner_width' => (string) $width, 'banner_height' => (string) $height];
        } elseif (!$errors && !$current['image']) {
            $errors[] = 'Choose an image to upload, or switch to linking one.';
        }
    }

    if (!$errors) {
        save_settings($new);
        // A new upload or a link replaces the old uploaded file.
        if (array_key_exists('banner_image', $new) && $current['image'] && $new['banner_image'] !== $current['image']) {
            delete_character_image($current['image']);
        }
        flash('The banner was saved.');
        redirect('/admin/banner');
    }
    $current['alt'] = $alt;
    $current['scope'] = $scope;
    $current['url'] = $mode === 'link' ? trim((string) ($_POST['image_url'] ?? '')) : $current['url'];
}

$preview = site_banner('/');
$pageTitle = 'Banner';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<p class="mb-4">A full-width image above the navbar. It always spans the page, and its height follows the image's shape, so a wide, short picture makes a slim banner.</p>

	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>

	<?php if ($preview): ?>
		<div class="caps form-label">Current banner</div>
		<img class="banner-preview mb-4" src="<?= e($preview['src']) ?>" alt="<?= e($preview['alt']) ?>"<?= $preview['external'] ? ' referrerpolicy="no-referrer"' : '' ?> />
	<?php endif ?>

	<form method="post" enctype="multipart/form-data" class="form-card banner-form" data-image-mode-form>
		<?= csrf_field() ?>
		<div class="caps form-label">Image</div>
		<div class="image-mode mb-3" role="radiogroup" aria-label="Image source">
			<label><input type="radio" name="image_mode" value="upload" <?= $mode === 'upload' ? 'checked' : '' ?> /> Upload a file</label>
			<label><input type="radio" name="image_mode" value="link" <?= $mode === 'link' ? 'checked' : '' ?> /> Link to an image</label>
		</div>
		<div data-mode-panel="upload" <?= $mode === 'upload' ? '' : 'hidden' ?>>
			<input type="hidden" name="MAX_FILE_SIZE" value="<?= UPLOAD_MAX_BYTES ?>" />
			<input class="form-control" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="Banner image" />
			<div class="form-text">JPG, PNG, WebP or GIF, up to 5 MB. About 2400 pixels wide looks sharp on big screens.<?= $current['image'] ? ' Leave empty to keep the current image.' : '' ?></div>
		</div>
		<div data-mode-panel="link" <?= $mode === 'link' ? '' : 'hidden' ?>>
			<input class="form-control" id="image_url" name="image_url" value="<?= e($current['url'] ?? '') ?>" maxlength="<?= IMAGE_URL_MAX ?>" placeholder="https://…/banner.png" inputmode="url" aria-label="Image link" />
			<div class="form-text">A direct link to the picture file.<?= $current['image'] ? ' Saving with a link removes the uploaded banner.' : '' ?></div>
			<div class="link-preview mt-3" hidden><img alt="Preview of the linked image" referrerpolicy="no-referrer" /></div>
		</div>

		<label class="caps form-label mt-4" for="alt">Description</label>
		<input class="form-control" id="alt" name="alt" value="<?= e($current['alt']) ?>" maxlength="200" placeholder="e.g. Three horses running across a misty field" />
		<div class="form-text">Read aloud by screen readers in place of the image. Optional.</div>

		<div class="caps form-label mt-4">Show on</div>
		<div class="image-mode" role="radiogroup" aria-label="Show on">
			<label><input type="radio" name="scope" value="all" <?= $current['scope'] !== 'home' ? 'checked' : '' ?> /> Every page</label>
			<label><input type="radio" name="scope" value="home" <?= $current['scope'] === 'home' ? 'checked' : '' ?> /> Home page only</label>
		</div>

		<div class="d-flex flex-wrap gap-3 mt-4">
			<button class="btn-site" type="submit">Save banner</button>
			<?php if ($preview || $current['image'] || setting('banner_url')): ?>
				<button class="btn-site btn-danger-site" type="submit" name="remove" value="1" formnovalidate onclick="return confirm('Remove the banner?')">Remove banner</button>
			<?php endif ?>
		</div>
	</form>
</section>
<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
