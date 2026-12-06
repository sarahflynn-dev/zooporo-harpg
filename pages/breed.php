<?php
// Breed page: the breed's description, then its horses.
// Admins edit the description right here: "Edit description" opens ?edit=1, which swaps the
// description for the rich text editor. It's stored as the setting breed_description:<slug>.
$slug = $params[0];
isset(breeds()[$slug]) || not_found();
$pageTitle = breeds()[$slug];
$settingKey = "breed_description:$slug";
$user = current_user();
$isAdmin = $user && $user['is_admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    csrf_check();
    $html = sanitize_literature((string) ($_POST['description'] ?? ''));
    save_settings([$settingKey => $html]); // empty removes it
    flash('The ' . breeds()[$slug] . ' description was ' . ($html ? 'saved.' : 'cleared.'));
    redirect("/breeds/$slug");
}

$editing = $isAdmin && isset($_GET['edit']);
$description = setting($settingKey);

$stmt = db()->prepare('SELECT id, name, show_name, breed, sex, image, thumb, image_url FROM characters WHERE breed = ? ORDER BY name COLLATE NOCASE');
$stmt->execute([$slug]);
$characters = $stmt->fetchAll();
?>
<section class="page-section">
	<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
		<h1 class="display page-title mb-0"><?= e(breeds()[$slug]) ?></h1>
		<?php if ($isAdmin && !$editing): ?>
			<a class="btn-site btn-sm btn-ghost" href="/breeds/<?= $slug ?>?edit=1#description-edit"><?= $description ? 'Edit description' : 'Add a description' ?></a>
		<?php endif ?>
	</div>

	<?php if ($editing): ?>
		<div class="d-flex gap-3 mb-4 form-actions">
			<button class="btn-site" type="submit" form="description-edit">Save description</button>
			<a class="btn-site btn-ghost" href="/breeds/<?= $slug ?>">Cancel</a>
		</div>
		<form method="post" class="form-card breed-description-form" id="description-edit">
			<?= csrf_field() ?>
			<label class="caps form-label" for="description">Description</label>
			<p class="form-text mt-0">History, standards, temperament, colors… Save with it empty to remove the description.</p>
			<?php $editorName = 'description'; $editorLabel = breeds()[$slug] . ' description'; $editorValue = $description; require __DIR__ . '/_rich_editor.php'; ?>
		</form>
		<div class="d-flex gap-3 mt-4 form-actions">
			<button class="btn-site" type="submit" form="description-edit">Save description</button>
			<a class="btn-site btn-ghost" href="/breeds/<?= $slug ?>">Cancel</a>
		</div>
		<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
	<?php elseif ($description): ?>
		<?php // Sanitized when saved (sanitize_literature), so it is printed as HTML. ?>
		<div class="story-section breed-description" id="description">
			<div class="literature"><?= $description ?></div>
		</div>
	<?php elseif ($isAdmin): ?>
		<p class="form-text">No description yet.</p>
	<?php endif ?>

	<div class="d-flex align-items-center justify-content-between gap-3 mt-5 mb-4">
		<h2 class="caps mb-0">Horses</h2>
		<?php if (can_add_horses()): ?><a class="link-arrow caps" href="/horses/new">Add one</a><?php endif ?>
	</div>
	<?php if (!$characters): ?>
		<p>No <?= e(breeds()[$slug]) ?> horses yet.</p>
	<?php else: ?>
		<div class="row g-4">
			<?php foreach ($characters as $c): ?>
				<?php horse_card($c); ?>
			<?php endforeach ?>
		</div>
	<?php endif ?>
</section>
