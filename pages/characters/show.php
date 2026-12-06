<?php
$stmt = db()->prepare('SELECT c.*, s.name AS stable_name FROM characters c LEFT JOIN stables s ON s.id = c.stable_id WHERE c.id = ?');
$stmt->execute([$params[0]]);
$c = $stmt->fetch() ?: not_found();
$canEdit = can_add_horses() && current_user()['id'] === $c['user_id'];
$pageTitle = $c['name'];

$facts = array_filter([
    'Horse ID' => $c['horse_id'],
    'Breed' => breed_name($c['breed']),
    'Stable' => $c['stable_name'],
    'Sex' => $c['sex'],
    'Height' => $c['height'],
    'Age' => $c['age'],
], fn($v) => $v !== null && $v !== '');
$links = load_links($c['id']);
$lineage = load_lineage($c['id']);
$foals = load_foals($c['id']);
?>
<section class="page-section">
	<a class="link-arrow plain caps mb-4 d-inline-flex back-link" href="/horses">All horses</a>
	<div class="row g-5 profile-row">
		<?php if ($canEdit): ?>
			<?php // Edit and delete, as icons at the row's top right. ?>
			<div class="profile-actions">
				<a class="btn-icon" href="/horses/<?= $c['id'] ?>/edit" title="Edit <?= e($c['name']) ?>" aria-label="Edit <?= e($c['name']) ?>">
					<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9a2.83 2.83 0 0 0-4-4L4 16v4Z"/><path d="m13.5 6.5 4 4"/></svg>
				</a>
				<form method="post" action="/horses/<?= $c['id'] ?>/delete" onsubmit="return confirm('Delete this horse? This cannot be undone.')">
					<?= csrf_field() ?>
					<button class="btn-icon btn-icon-danger" type="submit" title="Delete <?= e($c['name']) ?>" aria-label="Delete <?= e($c['name']) ?>">
						<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16"/><path d="M9.5 7V4.5h5V7"/><path d="M6 7l1 12.5h10L18 7"/><path d="M10 11v5M14 11v5"/></svg>
					</button>
				</form>
			</div>
		<?php endif ?>
		<?php // As tall as the info column: the Official Base toggle at the top right, the art centered, the links at the bottom. ?>
		<div class="col-lg-7 profile-art-col">
			<?php
			// Each picture is an upload here or a link to another site (shown from there).
			$mainArt = picture_src($c['image'], $c['image_url']);
			$baseArt = picture_src($c['base_image'], $c['base_image_url']);
			?>
			<?php if ($mainArt && $baseArt): ?>
				<?php // The full main artwork, uncropped (the thumbnail is only for cards), and a toggle to the base artwork. ?>
				<figure class="art-switch art-stage" data-art-switch>
					<img class="profile-artwork" src="<?= e($mainArt) ?>" alt="<?= e($c['name']) ?>" data-art="main" referrerpolicy="no-referrer" />
					<img class="profile-artwork" src="<?= e($baseArt) ?>" alt="<?= e($c['name']) ?>: base artwork" data-art="base" loading="lazy" referrerpolicy="no-referrer" hidden />
					<button class="art-toggle caps" type="button" aria-pressed="false" data-art-toggle>
						Official Base
					</button>
				</figure>
			<?php elseif ($mainArt || $baseArt): ?>
				<div class="art-stage">
					<img class="profile-artwork" src="<?= e($mainArt ?? $baseArt) ?>" alt="<?= e($c['name']) ?>" referrerpolicy="no-referrer" />
				</div>
			<?php else: ?>
				<div class="art-stage">
					<div class="arch-outline">
						<div class="arch character-portrait"><div class="no-image" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></div></div>
					</div>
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
			<?php // Info / Lineage / Foals tabs (Bootstrap tabs; without JavaScript only Info shows). ?>
			<ul class="nav profile-tabs mt-4" role="tablist">
				<li role="presentation"><button class="caps active" id="tab-info" data-bs-toggle="tab" data-bs-target="#pane-info" type="button" role="tab" aria-controls="pane-info" aria-selected="true">Info</button></li>
				<li role="presentation"><button class="caps" id="tab-lineage" data-bs-toggle="tab" data-bs-target="#pane-lineage" type="button" role="tab" aria-controls="pane-lineage" aria-selected="false">Lineage</button></li>
				<li role="presentation"><button class="caps" id="tab-foals" data-bs-toggle="tab" data-bs-target="#pane-foals" type="button" role="tab" aria-controls="pane-foals" aria-selected="false">Foals<?= $foals ? ' <span class="tab-count">' . count($foals) . '</span>' : '' ?></button></li>
			</ul>
			<div class="tab-content profile-card profile-card-tabbed">
			<div class="tab-pane fade show active" id="pane-info" role="tabpanel" aria-labelledby="tab-info" tabindex="0">
			<?php if ($prestige = prestige_display($c)): ?>
				<?php // The prestige bar (set on the horse form; see includes/prestige.php). ?>
				<div class="prestige">
					<div class="prestige-head">
						<span class="visually-hidden">Prestige:</span>
						<span class="caps prestige-value"><?= e($prestige['text']) ?><?php if ($prestige['rank']): ?> <span class="prestige-rank">(<?= e($prestige['rank']) ?>)</span><?php endif ?></span>
					</div>
					<div class="prestige-bar" role="progressbar" aria-label="Prestige" aria-valuenow="<?= $prestige['value'] ?>" aria-valuemin="<?= (int) $c['prestige_min'] ?>" aria-valuemax="<?= (int) $c['prestige_max'] ?>" aria-valuetext="<?= e($prestige['text'] . ($prestige['rank'] ? " ({$prestige['rank']})" : '')) ?>">
						<span style="width: <?= $prestige['percent'] ?>%"></span>
					</div>
					<div class="prestige-scale"><span><?= $prestige['min'] ?></span><span><?= $prestige['max'] ?></span></div>
				</div>
			<?php endif ?>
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
			<?php if ($otherInfo = sanitize_literature((string) ($c['other_info'] ?? ''))): ?>
				<h2 class="caps mt-4 mb-2">Other</h2>
				<div class="literature other-info"><?= $otherInfo ?></div>
			<?php endif ?>
			</div>

			<div class="tab-pane fade" id="pane-lineage" role="tabpanel" aria-labelledby="tab-lineage" tabindex="0">
					<?php
					// A pedigree table: the sire's side on top, the dam's below, generations left to right.
					// Rows follow the cells depth first: row 1 holds Sire, SS and SSS; the next SSD; and so on.
					// On phones the cells stack into an indented tree (see .pedigree in style.css).
					$rows = [['s', 'ss', 'sss'], ['ssd'], ['sd', 'sds'], ['sdd'], ['d', 'ds', 'dss'], ['dsd'], ['dd', 'dds'], ['ddd']];
					?>
					<table class="pedigree">
						<caption class="visually-hidden">Lineage of <?= e($c['name']) ?></caption>
						<tbody>
							<?php foreach ($rows as $row): ?>
								<tr>
									<?php foreach ($row as $slot): ?>
										<?php
										$gen = strlen($slot);
										$entry = $lineage[$slot] ?? null;
										// Which half of its parent's bracket a cell is: the sire-side ("upper") or dam-side ("lower") child.
										$half = $gen > 1 ? (str_ends_with($slot, 's') ? 'upper' : 'lower') : 'root';
										// A popover (Bootstrap) with the phenotype and genotype, on hover or tap.
										$tip = $entry ? genetics_tip($entry['phenotype'], $entry['genotype']) : '';
										$known = $entry && strcasecmp($entry['name'], 'Unknown') !== 0;
										?>
										<td rowspan="<?= [1 => 4, 2 => 2, 3 => 1][$gen] ?>" class="gen-<?= $gen ?> <?= $half ?>">
											<div class="ped-card<?= $known ? '' : ' ped-unknown' ?><?= $tip ? ' has-tip' : '' ?>"<?= $tip ? ' data-bs-toggle="popover" data-bs-trigger="hover focus" data-bs-html="true" data-bs-placement="top" data-bs-title="' . e(lineage_relation($slot)) . '" data-bs-content="' . e($tip) . '" tabindex="0"' : '' ?>>
												<span class="ped-code caps" title="<?= e(lineage_relation($slot)) ?>"><?= lineage_label($slot) ?></span>
												<span class="ped-name"><?= $entry ? entry_link($entry['name'], $entry['url']) : 'Unknown' ?></span>
											</div>
										</td>
									<?php endforeach ?>
								</tr>
							<?php endforeach ?>
						</tbody>
					</table>
			</div>

			<div class="tab-pane fade" id="pane-foals" role="tabpanel" aria-labelledby="tab-foals" tabindex="0">
				<?php if ($foals): ?>
					<ul class="foal-list">
						<?php foreach ($foals as $foal): ?>
							<?php
							// The tooltip (Bootstrap, as HTML): phenotype and genotype. Values are escaped here,
							// and the whole tooltip again for the attribute.
							$tip = genetics_tip($foal['phenotype'], $foal['genotype']);
							?>
							<li class="foal-item"<?= $tip ? ' data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" data-bs-title="' . e($tip) . '" tabindex="0"' : '' ?>>
								<span class="foal-name"><?= entry_link($foal['name'], $foal['url']) ?></span>
								<?php if ($foal['sex']): ?><span class="foal-sex caps"><?= e($foal['sex']) ?></span><?php endif ?>
							</li>
						<?php endforeach ?>
					</ul>
				<?php else: ?>
					<p class="tab-empty"><?= e($c['name']) ?> has no foals.</p>
				<?php endif ?>
			</div>
			</div>
		</div>
	</div>
	<?php if ($c['story']): ?>
		<?php // Full width below the image and details. sanitize_literature() also turns older plain-text stories into paragraphs. ?>
		<div class="story-section mt-5">
			<h2 class="caps story-heading">Backstory</h2>
			<div class="story literature"><?= sanitize_literature($c['story']) ?></div>
		</div>
	<?php endif ?>
	<?php render_works('horses', (int) $c['id']); ?>
</section>
