<?php
// The main picture of a stable, handler or pet page and, when there are more images, a strip of
// them to click through (static/js/profile-gallery.js; without JavaScript each opens on its own).
// Expects $gallery (profile_gallery()), $p and $galleryMain: the markup to wrap the big picture in.
$first = $gallery[0] ?? null;
?>
<?php if ($first): ?>
	<?php [$open, $close] = $galleryMain; echo $open; ?>
		<img class="profile-artwork" src="<?= e($first['src']) ?>" alt="<?= e($p['name']) ?>" referrerpolicy="no-referrer" data-gallery-main />
	<?= $close ?>
	<p class="image-caption" data-gallery-caption <?= $first['caption'] ? '' : 'hidden' ?>><?= e($first['caption'] ?? '') ?></p>
	<?php if (count($gallery) > 1): ?>
		<div class="image-strip" data-image-strip>
			<?php foreach ($gallery as $i => $g): ?>
				<a class="strip-thumb<?= $i === 0 ? ' is-active' : '' ?>" href="<?= e($g['src']) ?>" target="_blank" rel="noopener" data-caption="<?= e($g['caption'] ?? '') ?>" aria-label="Show image <?= $i + 1 ?><?= $g['caption'] ? ': ' . e($g['caption']) : '' ?>">
					<img src="<?= e($g['src']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
				</a>
			<?php endforeach ?>
		</div>
		<script src="<?= asset('/static/js/profile-gallery.js') ?>" defer></script>
	<?php endif ?>
<?php else: ?>
	<?php [$open, $close] = $galleryEmpty; echo $open; ?>
		<div class="no-image" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></div>
	<?= $close ?>
<?php endif ?>
