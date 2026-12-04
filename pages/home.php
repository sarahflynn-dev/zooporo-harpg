<?php
// The three newest gallery pieces for the Gallery section.
$latestArt = db()->query('SELECT id, title, image, thumb, image_url, literature IS NOT NULL AS literature FROM artworks ORDER BY created_at DESC, id DESC LIMIT 3')->fetchAll();
// The horse or gallery piece in the hero arch (chosen at /admin/featured).
$hero = featured_hero();
// Three horses picked at random on each visit for the Horse Profiles section.
$featuredHorses = db()->query('SELECT id, horse_id, name, breed, sex, personality FROM characters ORDER BY RANDOM() LIMIT 3')->fetchAll();
// The collage beside them: a random horse with a picture (one that appears in the gallery if any
// does), its Horse ID on the stamp, and a random gallery piece it's linked to on the card.
$collageHorse = db()->query("SELECT c.id, c.horse_id, c.name, c.image, c.thumb FROM characters c
    WHERE c.image IS NOT NULL
    ORDER BY EXISTS (SELECT 1 FROM artwork_subjects s WHERE s.subject_type = 'horses' AND s.subject_id = c.id) DESC, RANDOM()
    LIMIT 1")->fetch();
$collageWork = null;
if ($collageHorse) {
    $works = works_for('horses', $collageHorse['id']);
    $withImage = array_values(array_filter($works, fn($w) => artwork_card_image($w)));
    $pool = $withImage ?: $works; // prefer pieces with a picture
    $collageWork = $pool ? $pool[array_rand($pool)] : null;
}
?>
<section id="home" class="hero">
	<div class="row align-items-center g-4">
		<div class="col-auto d-none d-md-block align-self-start pt-5">
			<div class="hero-year">20<br />26</div>
		</div>
		<div class="col-lg">
			<h1 class="display hero-title mb-0">Zooporo</h1>
			<div class="hero-sub">HARPG</div>
			<p class="hero-tagline">
				Hi! I'm Sayjay! I'm a 26 year old HARPG player. This site displays my breed collection, characters, and stables.
			</p>
			<a class="hero-cta link-arrow caps" href="/gallery">Artwork</a>
		</div>
		<div class="col-lg-5">
			<div class="hero-figure">
				<?php if ($hero): ?>
					<a class="hero-link" href="<?= e($hero['url']) ?>">
						<div class="arch-outline">
							<div class="arch">
								<?php if ($hero['image']): ?>
									<img src="<?= e($hero['image']) ?>" alt="<?= e($hero['name'] ?? $hero['caption'] ?? '') ?>"<?= $hero['external'] ? ' referrerpolicy="no-referrer"' : '' ?> />
								<?php else: ?>
									<div class="arch-text"><span class="arch-mark" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></span><span><?= e($hero['caption'] ?? $hero['name']) ?></span></div>
								<?php endif ?>
							</div>
						</div>
					</a>
					<a class="fig-label" href="<?= e($hero['url']) ?>">
						<?php if ($hero['name']): ?><span class="fig-name"><?= e($hero['name']) ?></span><?php endif ?>
						<?php if ($hero['caption']): ?><span class="caps"><?= e($hero['caption']) ?></span><?php endif ?>
					</a>
				<?php else: ?>
					<div class="arch-outline">
						<div class="arch"><div class="arch-text"><span class="arch-mark" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></span></div></div>
					</div>
				<?php endif ?>
				<?php
					// The round stamp: the featured horse's ID (or its site number) over the badge, its sex below.
					// Without a horse (or a sex) it keeps the site's name.
					$stampHorse = $hero['horse'] ?? null;
					$stampTop = $stampHorse ? ($stampHorse['horse_id'] ?: str_pad((string) $stampHorse['id'], 2, '0', STR_PAD_LEFT)) : 'Zooporo';
					$stampBottom = ($stampHorse['sex'] ?? null) ?: 'HARPG';
				?>
				<div class="stamp"><span><?= e(mb_strtoupper($stampTop)) ?><b><i class="icon-badge" aria-hidden="true"></i></b><?= e(mb_strtoupper($stampBottom)) ?></span></div>
			</div>
		</div>
	</div>
</section>

<section id="gallery" class="olive showcase">
	<div class="row g-4 align-items-center">
		<div class="col-lg-3">
			<h2 class="display showcase-title mb-4">Gallery</h2>
			<div class="fs-4 mb-4 text-center" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></div>
			<div class="caps dot-list"><span>Art</span><span>Story</span><span>Horses</span></div>
		</div>
		<div class="col-lg-9">
			<div class="row g-4">
				<?php foreach ($latestArt as $a) artwork_card($a, 'col-6 col-md-3', true); ?>
				<?php if (!$latestArt): ?>
					<div class="col-6 col-md-3">
						<div class="showcase-card showcase-empty">
							<div class="arch"><div class="arch-text"><span class="arch-mark" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></span><span>Coming soon</span></div></div>
							<h3>Nothing yet</h3>
							<?php if (can_add_horses()): ?><a class="link-arrow caps" href="/gallery/new">Add the first piece</a><?php endif ?>
						</div>
					</div>
				<?php endif ?>
				<div class="col-6 col-md-3">
					<a class="showcase-card artwork-card" href="/gallery">
						<div class="arch"><div class="arch-text"><span class="arch-mark" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></span><span class="arch-btn caps">Full Gallery <span aria-hidden="true">&rarr;</span></span></div></div>
					</a>
				</div>
			</div>
		</div>
	</div>
</section>

<section id="horses" class="journal">
	<div class="row g-5 align-items-center">
		<div class="col-lg-4">
			<div class="collage">
				<?php if ($collageHorse): ?>
					<a class="photo-link" href="/horses/<?= $collageHorse['id'] ?>" title="<?= e($collageHorse['name']) ?>">
						<img class="photo" src="<?= e(character_thumb_url($collageHorse)) ?>" alt="<?= e($collageHorse['name']) ?>" />
					</a>
					<a class="postage" href="/horses/<?= $collageHorse['id'] ?>" aria-label="Horse ID of <?= e($collageHorse['name']) ?>">
						<?php // A tag with a ringed handle (the hole shows what's behind it), edged with a dotted line like the old stamp. ?>
						<svg class="ticket-shape" viewBox="0 0 100 65" aria-hidden="true" focusable="false"><defs><path id="ticket-outline" fill-rule="evenodd" d="M6.5 0H58C66 0 70 4 72.5 10C75 17 80 23 91.3 23A9.7 9.7 0 0 1 91.3 42.4C80 42.4 75 48 72.5 55C70 61 66 65 58 65H6.5A6.5 6.5 0 0 1 0 58.5V6.5A6.5 6.5 0 0 1 6.5 0ZM91.3 24.7A8 8 0 1 0 91.3 40.7A8 8 0 1 0 91.3 24.7Z"/><clipPath id="ticket-clip"><use href="#ticket-outline"/></clipPath></defs><use href="#ticket-outline" class="ticket-fill"/><use href="#ticket-outline" class="ticket-edge"/><path class="ticket-stitch" clip-path="url(#ticket-clip)" d="M6.5 0H58C66 0 70 4 72.5 10C75 17 80 23 91.3 23A9.7 9.7 0 0 1 91.3 42.4C80 42.4 75 48 72.5 55C70 61 66 65 58 65H6.5A6.5 6.5 0 0 1 0 58.5V6.5A6.5 6.5 0 0 1 6.5 0Z"/></svg>
						<span><?= e($collageHorse['horse_id'] ?: str_pad((string) $collageHorse['id'], 2, '0', STR_PAD_LEFT)) ?></span>
					</a>
					<?php if ($collageWork): ?>
						<?php $workImage = artwork_card_image($collageWork); ?>
						<a class="tape-card" href="/gallery/<?= $collageWork['id'] ?>" title="<?= e($collageWork['title']) ?>">
							<?php if ($workImage): ?>
								<img src="<?= e($workImage) ?>" alt="<?= e($collageWork['title']) ?>" <?= $collageWork['image'] ? '' : 'referrerpolicy="no-referrer"' ?> />
							<?php else: ?>
								<span><?= e($collageWork['title']) ?></span>
							<?php endif ?>
						</a>
					<?php endif ?>
				<?php else: ?>
					<div class="photo photo-empty"><span>No horses yet</span></div>
				<?php endif ?>
			</div>
		</div>
		<div class="col-lg-8">
			<h2 class="visually-hidden">Horse profiles</h2>
			<div class="row g-0">
				<?php if (!$featuredHorses): ?>
					<div class="col-12">
						<article class="entry">
							<h3>No horses yet</h3>
							<?php if (can_add_horses()): ?><a class="link-arrow caps" href="/horses/new">Add the first one</a><?php endif ?>
						</article>
					</div>
				<?php endif ?>
				<?php foreach ($featuredHorses as $h): ?>
					<div class="col-4">
						<article class="entry">
							<?php // The owner's Horse ID if set, otherwise the site's own number for the horse. ?>
							<div class="entry-num"><?= e($h['horse_id'] ?? sprintf('%02d', $h['id'])) ?></div>
							<h3><?= e($h['name']) ?></h3>
							<?php $facts = array_filter([BREEDS[$h['breed']] ?? $h['breed'], $h['sex']]); ?>
							<div class="caps entry-facts">
								<?php foreach (array_values($facts) as $i => $fact): ?>
									<span><?php if ($i): ?><i class="icon-badge entry-sep" aria-hidden="true"></i><?php endif ?><?= e($fact) ?></span>
								<?php endforeach ?>
							</div>
							<?php if ($h['personality']): ?>
								<div class="caps entry-personality"><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $h['personality']), 0, 70, '…')) ?></div>
							<?php endif ?>
							<hr class="entry-divider" />
							<a class="link-arrow caps" href="/horses/<?= (int) $h['id'] ?>">Read more</a>
						</article>
					</div>
				<?php endforeach ?>
			</div>
		</div>
	</div>
</section>
