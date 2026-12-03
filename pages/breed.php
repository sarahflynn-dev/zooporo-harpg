<?php
// Breed page: the breed's own write-up from pages/breeds/<slug>.php, then its characters.
$slug = $params[0];
$pageTitle = BREEDS[$slug];

$stmt = db()->prepare('SELECT id, name, show_name, breed, sex, image, thumb FROM characters WHERE breed = ? ORDER BY name COLLATE NOCASE');
$stmt->execute([$slug]);
$characters = $stmt->fetchAll();
?>
<section class="page-section">
	<h1 class="display page-title mb-4"><?= e(BREEDS[$slug]) ?></h1>
	<?php require __DIR__ . "/breeds/$slug.php"; ?>

	<div class="d-flex align-items-center justify-content-between gap-3 mt-5 mb-4">
		<h2 class="caps mb-0">Horses</h2>
		<?php if (can_add_horses()): ?><a class="link-arrow caps" href="/horses/new">Add one</a><?php endif ?>
	</div>
	<?php if (!$characters): ?>
		<p>No <?= e(BREEDS[$slug]) ?> horses yet.</p>
	<?php else: ?>
		<div class="row g-4">
			<?php foreach ($characters as $c): ?>
				<?php horse_card($c); ?>
			<?php endforeach ?>
		</div>
	<?php endif ?>
</section>
