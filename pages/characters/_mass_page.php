<?php
// The Mass Edit and Mass Upload pages' shared layout (pages/characters/mass_edit.php and
// mass_upload.php): title, Save / Cancel above and below, errors, then the table of rows
// (_mass_row.php). Expects $pageTitle, $errors and $mass: intro (HTML), save (button text),
// upload (true for new horses: a picture per row, and rows can be added and removed) and rows
// (each: key, h, stables, saved, dirty).
$actions = function () use ($mass): void { ?>
	<div class="d-flex flex-wrap align-items-center gap-3 form-actions">
		<button class="btn-site" type="submit" form="mass-form"><?= e($mass['save']) ?></button>
		<a class="btn-site btn-ghost" href="/horses">Cancel</a>
		<span class="form-text m-0" data-mass-count aria-live="polite"></span>
	</div>
<?php };
$row = function (array $r): void {
    ['key' => $key, 'h' => $h, 'stables' => $stables, 'saved' => $saved, 'dirty' => $dirty] = $r;
    require __DIR__ . '/_mass_row.php';
};
?>
<section class="page-section">
	<a class="link-arrow plain caps mb-4 d-inline-flex back-link" href="/horses">All horses</a>
	<h1 class="display page-title mb-2"><?= e($pageTitle) ?></h1>
	<p class="mb-4"><?= $mass['intro'] ?></p>
	<?php $actions() ?>
	<?php if ($errors): ?>
		<div class="form-error mt-4"><div><strong>Nothing was saved.</strong></div><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>

	<?php if (!$mass['rows'] && !$mass['upload']): ?>
		<p class="lead mt-4">No horses yet.</p>
	<?php else: ?>
		<?php if (!$mass['upload']): ?>
			<div class="mass-tools my-4">
				<input class="form-control form-control-sm" type="search" placeholder="Find a horse by name, ID, show name or owner" aria-label="Find a horse" data-mass-filter />
			</div>
		<?php endif ?>
		<form id="mass-form" method="post" class="form-card mass-edit<?= $mass['upload'] ? ' mt-4' : '' ?>" data-mass-form<?= $mass['upload'] ? ' enctype="multipart/form-data"' : '' ?> novalidate><?php // checked by mass-edit.js (changed rows only) and the server ?>
			<?= csrf_field() ?>
			<div class="table-responsive">
				<table class="table admin-table align-middle mass-table mb-0">
					<thead>
						<tr>
							<?= $mass['upload'] ? '<th>Picture</th><th title="Optional: a different picture to cut the thumbnail from">Thumbnail</th><th>Base artwork</th>' : '<th><span class="visually-hidden">Picture</span></th>' ?><th>Name *</th><th>Horse ID</th><th>Show name</th><th>Breed *</th><th>Stable</th><th>Sex</th>
							<th>Age</th><th>Height</th><th>Phenotype</th><th>Genotype</th><th><span class="visually-hidden">More</span></th>
						</tr>
					</thead>
					<?php foreach ($mass['rows'] as $r) $row($r); ?>
				</table>
			</div>
			<?php if ($mass['upload']): ?>
				<?php // A blank row, copied by "+ Add a horse" (mass-edit.js replaces __KEY__ with a new key). ?>
				<template data-mass-template><?php $row(['key' => '__KEY__', 'h' => $mass['blank'], 'stables' => $mass['stables'], 'saved' => null, 'dirty' => false]) ?></template>
				<button class="btn-site btn-sm btn-ghost mt-3" type="button" data-mass-add>+ Add a horse</button>
			<?php else: ?>
				<p class="form-text mt-3 mb-0" data-mass-none hidden>No horse matches that search.</p>
			<?php endif ?>
		</form>
		<div class="mt-4"><?php $actions() ?></div>
	<?php endif ?>
</section>
<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
<script src="<?= asset('/static/js/mass-edit.js') ?>" defer></script>
