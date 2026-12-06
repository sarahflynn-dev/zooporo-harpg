<?php // A profile's titled links, in a row under its picture (like horse pages). Expects $links. ?>
<?php if ($links): ?>
	<ul class="image-links">
		<?php foreach ($links as $link): ?>
			<li><a href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($link['title']) ?></a></li>
		<?php endforeach ?>
	</ul>
<?php endif ?>
