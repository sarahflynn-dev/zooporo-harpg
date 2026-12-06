<?php
// /stables/{id}, /handlers/{id}, /pets/{id}
$slug = $params[0];
$type = PROFILE_TYPES[$slug];
$t = $type['table'];

$stmt = db()->prepare("SELECT p.*" . ($type['in_stable'] ? ', s.name AS stable_name' : '') . "
    FROM $t p" . ($type['in_stable'] ? ' LEFT JOIN stables s ON s.id = p.stable_id' : '') . "
    WHERE p.id = ?");
$stmt->execute([$params[1]]);
$p = $stmt->fetch() ?: not_found();
$isOwner = can_add_horses() && current_user()['id'] === $p['user_id'];
$pageTitle = $p['name'];

// A stable lists its horses, handlers and pets together, as one grid of small thumbnails, each
// labeled with its breed and sex (horses), sex and species (pets) or role (handlers), one per line.
// A breed or species over SHORT_LABEL_MAX characters shows its abbreviation; a role, its first word. The tooltip shows the name (a handler's first name).
$members = [];
if ($slug === 'stables') {
    foreach (['horses' => 'characters', 'handlers' => 'handlers', 'pets' => 'pets'] as $key => $table) {
        $q = db()->prepare("SELECT * FROM $table WHERE stable_id = ? ORDER BY name COLLATE NOCASE");
        $q->execute([$p['id']]);
        foreach ($q->fetchAll() as $m) {
            $members[] = [
                'kind' => rtrim($key, 's'), 'url' => "/$key/{$m['id']}", 'name' => $m['name'],
                'tip' => $key === 'handlers' ? ($m['first_name'] ?: $m['name']) : $m['name'],
                'label' => array_values(array_filter(match ($key) { // the lines of the tile's label
                    'horses' => [breed_short_name($m['breed']), $m['sex']],
                    'handlers' => [mb_strlen((string) $m['role']) > SHORT_LABEL_MAX ? strtok($m['role'], ' ') : $m['role']], // a long role: its first word
                    'pets' => [PET_SEXES[$m['sex'] ?? ''] ?? null, short_label($m['species'], $m['species_abbr'] ?? '')],
                }, fn($line) => (string) $line !== '')),
                'breed' => $key === 'horses' ? $m['breed'] : '',
                'thumb' => character_thumb_url($m), 'added' => $m['created_at'],
            ];
        }
    }
    usort($members, fn($a, $b) => strcasecmp($a['name'], $b['name']));
    $memberBreeds = array_unique(array_filter(array_column($members, 'breed')));
    $memberKinds = array_count_values(array_column($members, 'kind'));
}

// The main image and any extra images (includes/profile_images.php).
$gallery = profile_gallery($p, load_profile_images($slug, (int) $p['id']));

$facts = [];
if ($type['in_stable'] && $p['stable_name']) {
    $facts['Stable'] = '<a href="/stables/' . (int) $p['stable_id'] . '">' . e($p['stable_name']) . '</a>';
}
if (isset($type['name_fact'])) $facts[$type['name_fact']] = e($p['name']); // stables: "Title"
$facts += profile_facts($type, $p);
$links = isset($type['links']) ? load_links($p['id'], $type['links']) : [];
?>
<section class="page-section">
	<a class="link-arrow plain caps mb-4 d-inline-flex back-link" href="/<?= $slug ?>">All <?= e(strtolower($type['title'])) ?></a>
	<?php if (!empty($type['banner'])): ?>
		<?php // Stables: the banner across the top, the name centered under it, then the picture in a frame beside the info. ?>
		<?php if ($banner = picture_src($p['banner_image'], $p['banner_image_url'])): $crop = banner_crop($p['banner_crop'] ?? null); ?>
			<div class="stable-banner<?= $crop ? ' is-cropped' : '' ?>"><img src="<?= e($banner) ?>" alt="" referrerpolicy="no-referrer"<?= $crop ? ' style="' . e($crop['img']) . '"' : '' ?> /></div>
		<?php endif ?>
		<h1 class="display page-title text-center stable-title"><?= e($p['name']) ?></h1>
		<div class="row g-5">
			<div class="col-lg-6 stable-art-col">
				<?php $galleryMain = $galleryEmpty = ['<div class="stable-frame">', '</div>']; require __DIR__ . '/_gallery.php'; ?>
				<?php require __DIR__ . '/_links.php'; ?>
			</div>
			<div class="col-lg-6">
				<?php require __DIR__ . '/_info.php'; ?>
			</div>
		</div>
	<?php else: ?>
	<div class="row g-5">
		<?php // As on horse pages: the art centered in a column as tall as the info, the links at the bottom. ?>
		<div class="col-lg-7 profile-art-col">
			<?php
			// The full main artwork (uploaded or linked), uncropped (the thumbnail is only for cards), centered.
			$galleryMain = ['<div class="art-stage">', '</div>'];
			$galleryEmpty = ['<div class="art-stage"><div class="arch-outline"><div class="arch character-portrait">', '</div></div></div>'];
			require __DIR__ . '/_gallery.php';
			require __DIR__ . '/_links.php';
			?>
		</div>
		<div class="col-lg-5">
			<p class="caps mb-1 opacity-75"><?= e(ucfirst($type['one'])) ?></p>
			<h1 class="display page-title mb-4"><?= e($p['name']) ?></h1>
			<?php require __DIR__ . '/_info.php'; ?>
		</div>
	</div>
	<?php endif ?>

	<?php if (isset(SUBJECT_TYPES[$slug])) render_works($slug, (int) $p['id']); ?>

	<?php if ($slug === 'stables'): ?>
		<div class="stable-members" data-members>
			<div class="member-heading d-flex flex-wrap align-items-center justify-content-between gap-3 mt-5 mb-4">
				<div>
					<h2 class="caps mb-1">Members <span class="member-count" data-member-count><?= count($members) ?></span></h2>
					<?php if ($isOwner): ?>
						<div class="member-add">
							<a href="/horses/new?stable=<?= $p['id'] ?>">+ Horse</a>
							<a href="/handlers/new?stable=<?= $p['id'] ?>">+ Handler</a>
							<a href="/pets/new?stable=<?= $p['id'] ?>">+ Pet</a>
						</div>
					<?php endif ?>
				</div>
				<?php if (count($members) > 1): ?>
					<div class="member-filters" role="group" aria-label="Filter members">
						<select class="form-select form-select-sm" name="member-kind" aria-label="Show">
							<option value="">Everyone</option>
							<?php foreach (['horse' => 'Horses', 'handler' => 'Handlers', 'pet' => 'Pets'] as $k => $label): ?>
								<?php if (!empty($memberKinds[$k])): ?><option value="<?= $k ?>"><?= $label ?> (<?= $memberKinds[$k] ?>)</option><?php endif ?>
							<?php endforeach ?>
						</select>
						<?php if ($memberBreeds): ?>
							<select class="form-select form-select-sm" name="member-breed" aria-label="Breed">
								<option value="">All breeds</option>
								<?php foreach ($memberBreeds as $b): ?><option value="<?= e($b) ?>"><?= e(breed_name($b)) ?></option><?php endforeach ?>
							</select>
						<?php endif ?>
						<select class="form-select form-select-sm" name="member-sort" aria-label="Sort">
							<option value="az">A–Z</option>
							<option value="za">Z–A</option>
							<option value="new">Newest</option>
							<option value="old">Oldest</option>
						</select>
					</div>
				<?php endif ?>
			</div>
			<?php if (!$members): ?>
				<p>No horses, handlers or pets yet.</p>
			<?php else: ?>
				<div class="member-grid">
					<?php foreach ($members as $m): ?>
						<a class="member-tile" href="<?= e($m['url']) ?>" data-kind="<?= $m['kind'] ?>" data-breed="<?= e($m['breed']) ?>" data-name="<?= e(mb_strtolower($m['name'])) ?>" data-added="<?= e($m['added']) ?>"
							data-bs-toggle="tooltip" data-bs-custom-class="member-tip" data-bs-title="<?= e($m['tip']) ?>" aria-label="<?= e($m['name']) ?> (<?= $m['kind'] ?>)<?= $m['label'] ? ': ' . e(implode(', ', $m['label'])) : '' ?>">
							<?php if ($m['thumb']): ?>
								<img src="<?= e($m['thumb']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
							<?php else: ?>
								<span class="member-initial" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($m['name'], 0, 1))) ?></span>
							<?php endif ?>
							<?php if ($m['label']): ?>
								<span class="member-kind" aria-hidden="true"><?php foreach ($m['label'] as $line): ?><span><?= e($line) ?></span><?php endforeach ?></span>
							<?php endif ?>
						</a>
					<?php endforeach ?>
				</div>
				<p class="form-text" data-member-none hidden>Nothing matches these filters.</p>
				<script src="<?= asset('/static/js/stable-members.js') ?>" defer></script>
			<?php endif ?>
		</div>
	<?php endif ?>
</section>
