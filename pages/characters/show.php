<?php
$stmt = db()->prepare('SELECT c.*, s.name AS stable_name FROM characters c LEFT JOIN stables s ON s.id = c.stable_id WHERE c.id = ?');
$stmt->execute([$params[0]]);
$c = $stmt->fetch() ?: not_found();
$canEdit = can_add_horses() && current_user()['id'] === $c['user_id'];
$pageTitle = $c['name'];

$facts = array_filter([
    'Horse ID' => $c['horse_id'],
    'Breed' => BREEDS[$c['breed']] ?? $c['breed'],
    'Stable' => $c['stable_name'],
    'Sex' => $c['sex'],
    'Age' => $c['age'],
], fn($v) => $v !== null && $v !== '');
$links = load_links($c['id']);
?>
<section class="page-section">
	<a class="link-arrow plain caps mb-4 d-inline-flex back-link" href="/horses">All horses</a>
	<div class="row g-5">
		<div class="col-lg-7">
			<?php if ($c['image'] && $c['base_image']): ?>
				<?php // The full main artwork, uncropped (the thumbnail is only for cards), and a toggle to the base artwork. ?>
				<figure class="art-switch" data-art-switch>
					<img class="profile-artwork" src="<?= e(character_image_url($c['image'])) ?>" alt="<?= e($c['name']) ?>" data-art="main" />
					<img class="profile-artwork" src="<?= e(character_image_url($c['base_image'])) ?>" alt="<?= e($c['name']) ?>: base artwork" data-art="base" loading="lazy" hidden />
					<button class="art-toggle caps" type="button" aria-pressed="false" data-art-toggle>
						<span data-label-main>Base art</span><span data-label-base hidden>Artwork</span>
					</button>
				</figure>
			<?php elseif ($c['image'] || $c['base_image']): ?>
				<img class="profile-artwork" src="<?= e(character_image_url($c['image'] ?? $c['base_image'])) ?>" alt="<?= e($c['name']) ?>" />
			<?php else: ?>
				<div class="arch-outline">
					<div class="arch character-portrait"><div class="no-image" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></div></div>
				</div>
			<?php endif ?>
			<?php if ($links): ?>
				<ul class="image-links">
					<?php foreach ($links as $link): ?>
						<li><a href="<?= e($link['url']) ?>" target="_blank" rel="noopener noreferrer nofollow"><?= e($link['title']) ?></a></li>
					<?php endforeach ?>
				</ul>
			<?php endif ?>
		</div>
		<div class="col-lg-5">
			<h1 class="display page-title mb-1"><?= e($c['name']) ?></h1>
			<?php if ($c['show_name']): ?><p class="show-name show-name-lg"><?= e($c['show_name']) ?></p><?php endif ?>
			<div class="profile-card mt-4">
			<dl class="facts">
				<?php foreach ($facts as $label => $value): ?>
					<dt class="caps"><?= $label ?></dt>
					<dd><?= $label === 'Stable' ? '<a href="/stables/' . (int) $c['stable_id'] . '">' . e($value) . '</a>' : e($value) ?></dd>
				<?php endforeach ?>
			</dl>
			<?php if ($c['genotype'] || $c['coat']): ?>
				<?php // Phenotype, then genotype, one row each with its own copy button. ?>
				<table class="genetics mt-4">
					<tbody>
						<?php foreach (['phenotype' => ['Phenotype', $c['coat']], 'genotype' => ['Genotype', $c['genotype']]] as $key => [$label, $value]): ?>
							<?php if (!$value) continue; ?>
							<tr>
								<th class="caps" scope="row"><?= $label ?></th>
								<td>
									<div class="genetics-cell">
										<code id="<?= $key ?>"><?= e($value) ?></code>
										<button class="btn-icon" type="button" data-copy="#<?= $key ?>" title="Copy <?= strtolower($label) ?>" aria-label="Copy <?= strtolower($label) ?>"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><rect x="8.5" y="8.5" width="11" height="11" rx="1.5"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></svg></button>
									</div>
								</td>
							</tr>
						<?php endforeach ?>
					</tbody>
				</table>
			<?php endif ?>
			<?php if ($c['personality']): ?>
				<h2 class="caps mt-4 mb-2">Personality</h2>
				<p><?= nl2br(e($c['personality'])) ?></p>
			<?php endif ?>
			</div>
			<?php if ($canEdit): ?>
				<div class="d-flex gap-3 mt-4">
					<a class="btn-site" href="/horses/<?= $c['id'] ?>/edit">Edit</a>
					<form method="post" action="/horses/<?= $c['id'] ?>/delete" onsubmit="return confirm('Delete this horse? This cannot be undone.')">
						<?= csrf_field() ?>
						<button class="btn-site btn-danger-site" type="submit">Delete</button>
					</form>
				</div>
			<?php endif ?>
		</div>
	</div>
	<?php if ($c['story']): ?>
		<?php // Full width below the image and details. sanitize_literature() also turns older plain-text stories into paragraphs. ?>
		<div class="story-section mt-5">
			<h2 class="caps story-heading">Story</h2>
			<div class="story literature"><?= sanitize_literature($c['story']) ?></div>
		</div>
	<?php endif ?>
	<?php render_works('horses', (int) $c['id']); ?>
</section>
