<?php
// Admin-only: choose the horse or gallery piece shown in the arch on the home page (featured_hero()).
require_admin();

$horses = db()->query('SELECT id, name, horse_id, image, image_url FROM characters ORDER BY name COLLATE NOCASE')->fetchAll();
$pieces = db()->query('SELECT id, title FROM artworks ORDER BY title COLLATE NOCASE')->fetchAll();
$choices = ['random' => true];
foreach ($horses as $h) $choices['horses:' . $h['id']] = true;
foreach ($pieces as $p) $choices['gallery:' . $p['id']] = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $choice = (string) ($_POST['featured'] ?? '');
    if (isset($choices[$choice])) {
        save_settings(['featured' => $choice]);
        flash('The featured entry was saved.');
    }
    redirect('/admin/featured');
}

$selected = setting('featured', 'random');
if (!isset($choices[$selected])) $selected = 'random'; // its horse or piece was deleted
$hero = featured_hero();
$pageTitle = 'Featured';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<p class="mb-4">The arch on the home page. It links to the horse or gallery piece, and its label shows the horse's name with its show name, or for a gallery piece, the first horse it features with the piece's title.</p>

	<div class="row g-5">
		<div class="col-md-7">
			<form method="post" class="form-card banner-form">
				<?= csrf_field() ?>
				<label class="caps form-label" for="featured">Featured on the home page</label>
				<select class="form-select" id="featured" name="featured">
					<option value="random" <?= $selected === 'random' ? 'selected' : '' ?>>A random horse (changes on every visit)</option>
					<?php if ($horses): ?>
						<optgroup label="Horses">
							<?php foreach ($horses as $h): ?>
								<option value="horses:<?= $h['id'] ?>" <?= $selected === 'horses:' . $h['id'] ? 'selected' : '' ?>><?= e($h['name'] . ($h['horse_id'] ? " ({$h['horse_id']})" : '') . ($h['image'] || $h['image_url'] ? '' : ' (no image)')) ?></option>
							<?php endforeach ?>
						</optgroup>
					<?php endif ?>
					<?php if ($pieces): ?>
						<optgroup label="Gallery">
							<?php foreach ($pieces as $p): ?>
								<option value="gallery:<?= $p['id'] ?>" <?= $selected === 'gallery:' . $p['id'] ? 'selected' : '' ?>><?= e($p['title']) ?></option>
							<?php endforeach ?>
						</optgroup>
					<?php endif ?>
				</select>
				<div class="form-text">If the chosen horse or piece is deleted, the home page goes back to a random horse.</div>
				<button class="btn-site mt-4" type="submit">Save</button>
			</form>
		</div>
		<div class="col-md-5">
			<div class="caps form-label">Showing now</div>
			<?php if ($hero): ?>
				<p class="mb-0"><a href="<?= e($hero['url']) ?>"><?= e($hero['name'] ?? $hero['caption'] ?? '') ?></a><?= $hero['name'] && $hero['caption'] ? ' — ' . e($hero['caption']) : '' ?></p>
			<?php else: ?>
				<p class="mb-0">Nothing yet: add a horse with an image or a gallery piece.</p>
			<?php endif ?>
		</div>
	</div>
</section>
