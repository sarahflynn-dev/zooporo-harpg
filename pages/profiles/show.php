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

// A stable lists its members.
$members = [];
if ($slug === 'stables') {
    foreach (['horses' => 'characters', 'handlers' => 'handlers', 'pets' => 'pets'] as $key => $table) {
        $q = db()->prepare("SELECT * FROM $table WHERE stable_id = ? ORDER BY name COLLATE NOCASE");
        $q->execute([$p['id']]);
        $members[$key] = $q->fetchAll();
    }
}

$facts = [];
if ($type['in_stable'] && $p['stable_name']) {
    $facts['Stable'] = '<a href="/stables/' . (int) $p['stable_id'] . '">' . e($p['stable_name']) . '</a>';
}
foreach ($type['fields'] as $field => $def) {
    if ($def['type'] === 'text' && ($p[$field] ?? '') !== '') {
        $facts[$def['label']] = e($p[$field]);
    }
}
?>
<section class="page-section">
	<a class="link-arrow plain caps mb-4 d-inline-flex back-link" href="/<?= $slug ?>">All <?= e(strtolower($type['title'])) ?></a>
	<div class="row g-5">
		<div class="col-lg-7">
			<?php if ($art = picture_src($p['image'], $p['image_url'])): ?>
				<?php // The full main artwork (uploaded or linked), uncropped; the thumbnail is only for cards. ?>
				<img class="profile-artwork" src="<?= e($art) ?>" alt="<?= e($p['name']) ?>" referrerpolicy="no-referrer" />
			<?php else: ?>
				<div class="arch-outline">
					<div class="arch character-portrait"><div class="no-image" aria-hidden="true"><i class="icon-badge" aria-hidden="true"></i></div></div>
				</div>
			<?php endif ?>
		</div>
		<div class="col-lg-5">
			<p class="caps mb-1 opacity-75"><?= e(ucfirst($type['one'])) ?></p>
			<h1 class="display page-title mb-4"><?= e($p['name']) ?></h1>
			<div class="profile-card">
			<?php if ($facts): ?>
				<dl class="facts">
					<?php foreach ($facts as $label => $html): ?>
						<dt class="caps"><?= e($label) ?></dt>
						<dd><?= $html ?></dd>
					<?php endforeach ?>
				</dl>
			<?php endif ?>
			<?php foreach ($type['fields'] as $field => $def): ?>
				<?php if ($def['type'] === 'textarea' && ($p[$field] ?? '') !== ''): ?>
					<h2 class="caps mt-4 mb-2"><?= e($def['label']) ?></h2>
					<div class="story"><?= nl2br(e($p[$field])) ?></div>
				<?php endif ?>
			<?php endforeach ?>
			</div>
			<?php if ($isOwner): ?>
				<div class="d-flex gap-3 mt-4">
					<a class="btn-site" href="/<?= $slug ?>/<?= $p['id'] ?>/edit">Edit</a>
					<form method="post" action="/<?= $slug ?>/<?= $p['id'] ?>/delete" onsubmit="return confirm('Delete this <?= $type['one'] ?>? This cannot be undone.<?= $slug === 'stables' ? ' Its horses, handlers and pets are kept but no longer belong to a stable.' : '' ?>')">
						<?= csrf_field() ?>
						<button class="btn-site btn-danger-site" type="submit">Delete</button>
					</form>
				</div>
			<?php endif ?>
		</div>
	</div>

	<?php if (isset(SUBJECT_TYPES[$slug])) render_works($slug, (int) $p['id']); ?>

	<?php if ($slug === 'stables'): ?>
		<?php foreach (['horses' => ['Horses', 'horse'], 'handlers' => ['Handlers', 'handler'], 'pets' => ['Pets', 'pet']] as $key => [$heading, $one]): ?>
			<div class="d-flex align-items-center justify-content-between gap-3 mt-5 mb-4 member-heading">
				<h2 class="caps mb-0"><?= $heading ?> (<?= count($members[$key]) ?>)</h2>
				<?php if ($isOwner): ?><a class="link-arrow caps" href="/<?= $key ?>/new?stable=<?= $p['id'] ?>">Add <?= $one ?></a><?php endif ?>
			</div>
			<?php if (!$members[$key]): ?>
				<p>No <?= strtolower($heading) ?> yet.</p>
			<?php else: ?>
				<div class="row g-4">
					<?php foreach ($members[$key] as $m):
						match ($key) {
							'horses' => horse_card($m),
							'handlers' => render_card("/handlers/{$m['id']}", $m['name'], character_thumb_url($m), (string) $m['role']),
							'pets' => render_card("/pets/{$m['id']}", $m['name'], character_thumb_url($m), (string) $m['species']),
						};
					endforeach ?>
				</div>
			<?php endif ?>
		<?php endforeach ?>
	<?php endif ?>
</section>
