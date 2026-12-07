<?php
// One horse in the Mass Edit / Mass Upload table: a <tbody data-mass-row> with the short fields in
// one row and the More panel (personality, links, Other, story) under it. Expects:
//   $key     the row's key in the form, h[$key][field] (a horse's id, or a new row's key)
//   $h       the values to show (name, horse_id, …, links)
//   $stables the stables it can be in (id => name)
//   $saved   the stored horse (Mass Edit), or null for a new one (Mass Upload)
//   $dirty   whether the row is posted again (it came back with errors)
$label = fn(string $what) => e($what) . ' of ' . e($h['name'] !== '' ? $h['name'] : 'the new horse');
$field = fn(string $name, int $max, string $what, string $extra = '') =>
    '<input class="form-control form-control-sm" name="h[' . $key . '][' . $name . ']" value="' . e((string) ($h[$name] ?? '')) . '" maxlength="' . $max . '" aria-label="' . $label($what) . '"' . $extra . ' />';
// A new horse's picture fields: a file (name {$file}_{key}), or else a link (h[key][{$file}_url]).
$picture = fn(string $file, string $what) => '<td class="mass-thumb"><div class="mass-picture">'
    . '<input class="form-control form-control-sm" type="file" name="' . $file . '_' . $key . '" accept="image/jpeg,image/png,image/webp,image/gif" aria-label="' . $label($what . ' file') . '" />'
    . '<input class="form-control form-control-sm" name="h[' . $key . '][' . $file . '_url]" value="' . e((string) ($h[$file . '_url'] ?? '')) . '" maxlength="' . IMAGE_URL_MAX . '" placeholder="or a link" inputmode="url" aria-label="' . $label($what . ' link') . '" />'
    . '</div></td>';
$search = mb_strtolower(implode(' ', $saved ? [$saved['name'], $saved['horse_id'], $saved['show_name'], $saved['username']] : []));
?>
<tbody class="mass-row" data-mass-row data-search="<?= e($search) ?>"<?= $dirty ? ' data-dirty="1"' : '' ?>>
	<tr>
		<?php if ($saved): ?>
			<td class="mass-thumb">
				<input type="hidden" name="h[<?= $key ?>][updated_at]" value="<?= e($h['updated_at'] ?? $saved['updated_at']) ?>" />
				<a href="/horses/<?= (int) $saved['id'] ?>" title="<?= e($saved['name']) ?>'s page (<?= e($saved['username']) ?>)" target="_blank" rel="noopener">
					<?php if ($thumb = character_thumb_url($saved)): ?>
						<img src="<?= e($thumb) ?>" alt="" loading="lazy" referrerpolicy="no-referrer" />
					<?php else: ?>
						<span aria-hidden="true"><?= e(mb_strtoupper(mb_substr($saved['name'], 0, 1))) ?></span>
					<?php endif ?>
					<span class="visually-hidden"><?= e($saved['name']) ?>'s page</span>
				</a>
			</td>
		<?php else: ?>
			<?php // A new horse's pictures: the main one, an optional picture to cut the thumbnail from instead, and the base artwork. ?>
			<?= $picture('image', 'Picture') ?>
			<?= $picture('thumb', 'Thumbnail picture') ?>
			<?= $picture('base', 'Base artwork') ?>
		<?php endif ?>
		<td><?= $field('name', 80, 'Name', ' required') ?></td>
		<td><?= $field('horse_id', 40, 'Horse ID', ' spellcheck="false" autocomplete="off"') ?></td>
		<td><?= $field('show_name', 120, 'Show name') ?></td>
		<td>
			<select class="form-select form-select-sm" name="h[<?= $key ?>][breed]" required aria-label="<?= $label('Breed') ?>">
				<option value="">Choose…</option>
				<?php foreach (breeds() as $slug => $name): ?><option value="<?= e($slug) ?>"<?= $slug === $h['breed'] ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach ?>
			</select>
		</td>
		<td>
			<select class="form-select form-select-sm" name="h[<?= $key ?>][stable_id]" aria-label="<?= $label('Stable') ?>">
				<option value="">No stable</option>
				<?php foreach ($stables as $sid => $sname): ?><option value="<?= $sid ?>"<?= (int) ($h['stable_id'] ?? 0) === $sid ? ' selected' : '' ?>><?= e($sname) ?></option><?php endforeach ?>
			</select>
		</td>
		<td>
			<select class="form-select form-select-sm" name="h[<?= $key ?>][sex]" aria-label="<?= $label('Sex') ?>">
				<option value="">—</option>
				<?php foreach (SEXES as $sex): ?><option<?= $sex === $h['sex'] ? ' selected' : '' ?>><?= $sex ?></option><?php endforeach ?>
			</select>
		</td>
		<td><?= $field('age', 40, 'Age') ?></td>
		<td><?= $field('height', 30, 'Height') ?></td>
		<td><?= $field('coat', 200, 'Phenotype', ' spellcheck="false" autocomplete="off"') ?></td>
		<td><?= $field('genotype', 300, 'Genotype', ' spellcheck="false" autocomplete="off"') ?></td>
		<td class="text-nowrap">
			<button class="btn-site btn-sm btn-ghost" type="button" data-mass-more aria-expanded="false" aria-controls="more-<?= $key ?>">More</button>
			<?php if (!$saved): ?><button class="btn-site btn-sm btn-ghost" type="button" data-mass-remove aria-label="Remove this row">×</button><?php endif ?>
		</td>
	</tr>
	<tr class="mass-more" id="more-<?= $key ?>" hidden>
		<td></td>
		<td colspan="<?= $saved ? 11 : 13 ?>">
			<div class="row g-3 py-2">
				<div class="col-lg-6">
					<label class="caps form-label" for="personality-<?= $key ?>">Personality</label>
					<textarea class="form-control" id="personality-<?= $key ?>" name="h[<?= $key ?>][personality]" rows="3" maxlength="2000"><?= e((string) $h['personality']) ?></textarea>
					<div class="caps form-label mt-3">Links</div>
					<div class="link-rows" data-link-rows data-max="<?= LINKS_MAX ?>">
						<?php foreach ([...$h['links'], ['title' => '', 'url' => '']] as $i => $link): ?>
							<div class="link-row">
								<input class="form-control" name="h[<?= $key ?>][links][<?= $i ?>][title]" value="<?= e($link['title']) ?>" maxlength="80" placeholder="Title" aria-label="Link title" />
								<input class="form-control" name="h[<?= $key ?>][links][<?= $i ?>][url]" value="<?= e($link['url']) ?>" maxlength="500" placeholder="https://…" aria-label="Link address" inputmode="url" />
								<button class="btn-site btn-ghost link-remove" type="button" aria-label="Remove this link">×</button>
							</div>
						<?php endforeach ?>
					</div>
					<button class="btn-site btn-sm btn-ghost mt-2" type="button" data-link-add>+ Add link</button>
					<?php if ($saved): ?>
						<p class="form-text mt-3 mb-0">Owner: <?= e($saved['username']) ?> · <a href="/horses/<?= (int) $saved['id'] ?>/edit" target="_blank" rel="noopener">Pictures, lineage, foals and prestige</a></p>
					<?php endif ?>
				</div>
				<div class="col-lg-6">
					<div class="editor-short">
						<div class="caps form-label">Other</div>
						<?php $editorName = "h[$key][other_info]"; $editorLabel = 'Other'; $editorValue = $h['other_info']; require __DIR__ . '/../_rich_editor.php'; ?>
					</div>
					<div class="caps form-label mt-3">Story &amp; background</div>
					<?php $editorName = "h[$key][story]"; $editorLabel = 'Story and background'; $editorValue = $h['story']; require __DIR__ . '/../_rich_editor.php'; ?>
				</div>
			</div>
		</td>
	</tr>
</tbody>
