<?php // One card in a grid of horses / stables / handlers / pets. Rendered by render_card(). ?>
<div class="col-6 col-md-4 col-lg-3">
	<a class="character-card" href="<?= e($url) ?>">
		<div class="arch">
			<?php if ($thumbUrl): ?>
				<img src="<?= e($thumbUrl) ?>" alt="<?= e($name) ?>" loading="lazy" referrerpolicy="no-referrer" />
			<?php else: ?>
				<div class="no-image" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></div>
			<?php endif ?>
		</div>
		<h2><?= e($name) ?></h2>
		<?php if ($showName): ?><div class="show-name"><?= e($showName) ?></div><?php endif ?>
		<?php if ($subtitle !== ''): ?><div class="caps"><?= e($subtitle) ?></div><?php endif ?>
	</a>
</div>
