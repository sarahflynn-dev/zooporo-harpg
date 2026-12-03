<?php
$stmt = db()->prepare('SELECT * FROM artworks WHERE id = ?');
$stmt->execute([$params[0]]);
$a = $stmt->fetch() ?: not_found();
$isOwner = can_add_horses() && current_user()['id'] === $a['user_id'];
$pageTitle = $a['title'];
$featured = featured_subjects($a['id']);
$links = load_links($a['id'], 'artwork');
$imageUrl = $a['image'] ? character_image_url($a['image']) : $a['image_url'];
?>
<section class="page-section artwork-page">
	<a class="link-arrow plain caps mb-4 d-inline-flex back-link" href="/gallery">Gallery</a>
	<h1 class="display page-title mb-4"><?= e($a['title']) ?></h1>

	<?php if ($featured): ?>
		<dl class="featured-list">
			<?php foreach ($featured as $type => $rows): ?>
				<dt class="caps"><?= SUBJECT_TYPES[$type]['title'] ?></dt>
				<dd>
					<?php foreach ($rows as $s): ?>
						<a class="featured-chip" href="/<?= $type ?>/<?= (int) $s['id'] ?>"><?= e($s['name']) ?><span class="framing"><?= FRAMINGS[$s['framing']] ?? '' ?></span></a>
					<?php endforeach ?>
				</dd>
			<?php endforeach ?>
		</dl>
	<?php endif ?>

	<?php if ($imageUrl): ?>
		<figure class="artwork-figure mb-5">
			<img class="profile-artwork" src="<?= e($imageUrl) ?>" alt="<?= e($a['title']) ?>"<?= $a['image'] ? '' : ' referrerpolicy="no-referrer"' ?> />
		</figure>
	<?php endif ?>

	<?php if ($links): ?>
		<ul class="image-links artwork-links mb-5">
			<?php foreach ($links as $link): ?>
				<li><a href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($link['title']) ?></a><span class="link-host"><?= e(preg_replace('/^www\./i', '', (string) parse_url($link['url'], PHP_URL_HOST))) ?></span></li>
			<?php endforeach ?>
		</ul>
	<?php endif ?>

	<?php if ($a['literature']): ?>
		<?php // Sanitized when saved (sanitize_literature), so it is printed as HTML. ?>
		<article class="literature"><?= $a['literature'] ?></article>
	<?php endif ?>

	<?php if ($isOwner): ?>
		<div class="d-flex gap-3 mt-5">
			<a class="btn-site" href="/gallery/<?= $a['id'] ?>/edit">Edit</a>
			<form method="post" action="/gallery/<?= $a['id'] ?>/delete" onsubmit="return confirm('Delete this piece? This cannot be undone.')">
				<?= csrf_field() ?>
				<button class="btn-site btn-danger-site" type="submit">Delete</button>
			</form>
		</div>
	<?php endif ?>
</section>
