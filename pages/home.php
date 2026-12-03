<?php
// The three newest gallery pieces for the Gallery section.
$latestArt = db()->query('SELECT id, title, image, thumb, image_url, literature IS NOT NULL AS literature FROM artworks ORDER BY created_at DESC, id DESC LIMIT 3')->fetchAll();
// Three horses picked at random on each visit for the Horse Profiles section.
$featuredHorses = db()->query('SELECT id, horse_id, name, breed, sex, personality FROM characters ORDER BY RANDOM() LIMIT 3')->fetchAll();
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
				Digital horse art.<br />
				Breeds, stories, and lore.<br />
				A home for <em>every critter</em><br />
				<em>I've made.</em>
			</p>
			<a class="hero-cta link-arrow caps" href="/gallery">View the gallery</a>
		</div>
		<div class="col-lg-5">
			<div class="hero-figure">
				<div class="arch-outline">
					<div class="arch">
						<img src="https://placehold.co/600x840/424F34/E8E3D6?text=WILD+SPIRIT" alt="Wild Spirit placeholder" />
					</div>
				</div>
				<div class="stamp"><span>ZOOPORO<b>❦</b>HARPG</span></div>
				<div class="fig-label">
					Fig. 001<br />
					<span class="caps">Featured artwork<br />Wild Spirit</span>
				</div>
			</div>
		</div>
	</div>
</section>

<section id="gallery" class="olive showcase">
	<div class="row g-4 align-items-center">
		<div class="col-lg-3">
			<h2 class="display showcase-title mb-4">Gallery</h2>
			<div class="fs-4 mb-4" aria-hidden="true">✧</div>
			<div class="caps dot-list"><span>Art</span><span>Story</span><span>Horses</span></div>
		</div>
		<div class="col-lg-9">
			<div class="row g-4">
				<?php foreach ($latestArt as $a) artwork_card($a, 'col-6 col-md-3', true); ?>
				<?php if (!$latestArt): ?>
					<div class="col-6 col-md-3">
						<div class="showcase-card showcase-empty">
							<div class="arch"><div class="arch-text"><span class="arch-mark" aria-hidden="true">❦</span><span>Coming soon</span></div></div>
							<h3>Nothing yet</h3>
							<?php if (can_add_horses()): ?><a class="link-arrow caps" href="/gallery/new">Add the first piece</a><?php endif ?>
						</div>
					</div>
				<?php endif ?>
				<div class="col-6 col-md-3">
					<a class="showcase-card artwork-card" href="/gallery">
						<div class="arch"><div class="arch-text"><span class="arch-mark" aria-hidden="true">✧</span><span>Full gallery</span></div></div>
						<h3>Full Gallery</h3>
						<span class="link-arrow caps">View all</span>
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
				<img class="photo" src="https://placehold.co/700x600/3B4436/E8E3D6?text=WOODLAND" alt="Woodland placeholder" />
				<img class="postage" src="https://placehold.co/300x400/A08660/23261B?text=26" alt="" />
				<img class="tape-card" src="https://placehold.co/300x400/DDD6C5/4A4D3E?text=SKETCH" alt="" />
			</div>
		</div>
		<div class="col-md-5 col-lg-3">
			<h2 class="display journal-title mb-3">Horse<br />Profiles</h2>
			<p class="journal-sub mb-0">Stories behind<br />the <em>horses.</em></p>
		</div>
		<div class="col-md-7 col-lg-5">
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
							<div class="caps">
								<?= e(trim((BREEDS[$h['breed']] ?? $h['breed']) . ' ' . mb_strtolower((string) $h['sex']))) ?>
								<?php if ($h['personality']): ?><br /><?= e(mb_strimwidth(preg_replace('/\s+/', ' ', $h['personality']), 0, 70, '…')) ?><?php endif ?>
							</div>
							<a class="link-arrow caps" href="/horses/<?= (int) $h['id'] ?>">Read more</a>
						</article>
					</div>
				<?php endforeach ?>
			</div>
		</div>
	</div>
</section>
