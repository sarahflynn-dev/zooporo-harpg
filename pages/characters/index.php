<?php
$breed = (string) ($_GET['breed'] ?? '');
if ($breed !== '' && !isset(breeds()[$breed])) {
    $breed = '';
}

$sql = 'SELECT id, name, show_name, breed, sex, age, image, thumb, image_url FROM characters';
$args = [];
if ($breed !== '') {
    $sql .= ' WHERE breed = ?';
    $args[] = $breed;
}
$stmt = db()->prepare($sql . ' ORDER BY name COLLATE NOCASE');
$stmt->execute($args);
$characters = $stmt->fetchAll();
$groups = array_fill_keys(array_keys(breeds()), []);
foreach ($characters as $c) $groups[isset($groups[$c['breed']]) ? $c['breed'] : ''][] = $c; // '' = a breed that's gone
$groups = array_filter($groups);
$pageTitle = 'Horses';
?>
<section class="page-section">
	<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
		<div>
			<h1 class="display page-title mb-2">Horses</h1>
			<p class="caps mb-0"><?= count($characters) ?> <?= count($characters) === 1 ? 'horse' : 'horses' ?><?= $breed ? ' • ' . e(breeds()[$breed]) : '' ?></p>
		</div>
		<div class="d-flex flex-wrap gap-3 align-items-center">
			<form method="get" class="d-flex gap-2">
				<select class="form-select form-select-sm" name="breed" onchange="this.form.submit()" aria-label="Filter by breed">
					<option value="">All breeds</option>
					<?php foreach (breeds() as $slug => $label): ?>
						<option value="<?= e($slug) ?>" <?= $slug === $breed ? 'selected' : '' ?>><?= e($label) ?></option>
					<?php endforeach ?>
				</select>
				<noscript><button class="btn-site btn-sm">Filter</button></noscript>
			</form>
			<?php if (current_user()['is_admin'] ?? false): ?>
				<a class="btn-site btn-ghost" href="/horses/mass-edit">Mass Edit</a>
				<a class="btn-site btn-ghost" href="/horses/mass-upload">Mass Upload</a>
			<?php endif ?>
			<?php if (can_add_horses()): ?>
				<a class="btn-site" href="/horses/new">+ Add horse</a>
			<?php endif ?>
		</div>
	</div>

	<?php if (!$characters): ?>
		<p class="lead">No horses yet<?= can_add_horses() ? '. <a href="/horses/new">Add the first one</a>.' : '.' ?></p>
	<?php else: ?>
		<?php // Grouped by breed, in the breeds' order (horses of a deleted breed last), each under a divider with its name. ?>
		<?php foreach ($groups as $slug => $group): ?>
			<section class="breed-group" aria-labelledby="breed-<?= e($slug) ?>">
				<h2 class="breed-divider caps" id="breed-<?= e($slug) ?>"><span><?= e(isset(breeds()[$slug]) ? breeds()[$slug] : 'Other') ?> <span class="breed-divider-count"><?= count($group) ?></span></span></h2>
				<div class="horse-grid">
					<?php foreach ($group as $c): ?>
						<?php horse_card($c); ?>
					<?php endforeach ?>
				</div>
			</section>
		<?php endforeach ?>
	<?php endif ?>
</section>
