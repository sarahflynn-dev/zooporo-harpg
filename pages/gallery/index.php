<?php
$pieces = db()->query('SELECT id, title, image, thumb, image_url, literature IS NOT NULL AS literature FROM artworks ORDER BY created_at DESC, id DESC')->fetchAll();
$pageTitle = 'Gallery';
?>
<section class="page-section">
	<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
		<div>
			<h1 class="display page-title mb-2">Gallery</h1>
			<p class="caps mb-0"><?= count($pieces) ?> <?= count($pieces) === 1 ? 'piece' : 'pieces' ?></p>
		</div>
		<?php if (can_add_horses()): ?>
			<a class="btn-site" href="/gallery/new">+ Add to gallery</a>
		<?php endif ?>
	</div>

	<?php if (!$pieces): ?>
		<p class="lead">Nothing in the gallery yet<?= can_add_horses() ? '. <a href="/gallery/new">Add the first piece</a>.' : '.' ?></p>
	<?php else: ?>
		<div class="row g-4">
			<?php foreach ($pieces as $a) artwork_card($a); ?>
		</div>
	<?php endif ?>
</section>
