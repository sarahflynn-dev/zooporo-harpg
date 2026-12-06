<?php // The info column of a stable, handler or pet page: facts, rich text sections, and Edit/Delete for the owner. ?>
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
		<?php if ($def['type'] === 'rich' && ($html = sanitize_literature((string) ($p[$field] ?? '')))): ?>
			<h2 class="caps mt-4 mb-2"><?= e($def['label']) ?></h2>
			<div class="story literature"><?= $html ?></div>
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
