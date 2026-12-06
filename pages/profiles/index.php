<?php
// /stables, /handlers, /pets: everyone's, alphabetically.
$type = PROFILE_TYPES[$params[0]];
$slug = $params[0];
$t = $type['table'];

if ($type['in_stable']) {
    $rows = db()->query("SELECT p.*, s.name AS stable_name FROM $t p LEFT JOIN stables s ON s.id = p.stable_id ORDER BY p.name COLLATE NOCASE")->fetchAll();
} else {
    $rows = db()->query("SELECT p.*, u.username,
            (SELECT COUNT(*) FROM characters c WHERE c.stable_id = p.id) AS horses
        FROM $t p JOIN users u ON u.id = p.user_id ORDER BY p.name COLLATE NOCASE")->fetchAll();
}
$pageTitle = $type['title'];
?>
<section class="page-section">
	<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
		<div>
			<h1 class="display page-title mb-2"><?= e($type['title']) ?></h1>
			<p class="caps mb-0"><?= count($rows) ?> <?= e(count($rows) === 1 ? $type['one'] : strtolower($type['title'])) ?></p>
		</div>
		<?php if (can_add_horses()): ?>
			<a class="btn-site" href="/<?= $slug ?>/new">+ Add <?= e($type['one']) ?></a>
		<?php endif ?>
	</div>

	<?php if (!$rows): ?>
		<p class="lead">No <?= e(strtolower($type['title'])) ?> yet<?= can_add_horses() ? '. <a href="/' . $slug . '/new">Add the first one</a>.' : '.' ?></p>
	<?php elseif ($slug === 'stables'): ?>
		<?php // Stables: wide cards, each showing its banner (or else its main picture), with its name and, under it, its facility. ?>
		<div class="stable-list">
			<?php foreach ($rows as $r):
				$bg = picture_src($r['banner_image'], $r['banner_image_url']) ?? picture_src($r['image'], $r['image_url']);
				$focus = picture_src($r['banner_image'], $r['banner_image_url']) ? (banner_crop($r['banner_crop'])['focus'] ?? null) : null; // the banner's crop ?>
				<a class="stable-card<?= $bg ? ' has-image' : '' ?>" href="/stables/<?= (int) $r['id'] ?>">
					<?php if ($bg): ?><img class="stable-card-bg" src="<?= e($bg) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"<?= $focus ? ' style="object-position:' . e($focus) . '"' : '' ?> /><?php endif ?>
					<span class="stable-card-text">
						<span class="stable-card-name"><?= e($r['name']) ?></span>
						<?php if ($r['facility']): ?><span class="stable-card-facility"><?= e($r['facility']) ?></span><?php endif ?>
					</span>
				</a>
			<?php endforeach ?>
		</div>
	<?php else: ?>
		<div class="row g-4">
			<?php foreach ($rows as $r):
				$subtitle = match ($slug) {
					'stables' => $r['horses'] . ($r['horses'] == 1 ? ' horse' : ' horses') . ' • ' . $r['username'],
					'handlers' => implode(' • ', array_filter([$r['role'], $r['stable_name']])),
					'pets' => implode(' • ', array_filter([$r['species'], $r['stable_name']])),
				};
				render_card("/$slug/{$r['id']}", $r['name'], character_thumb_url($r), $subtitle);
			endforeach ?>
		</div>
	<?php endif ?>
</section>
