<?php
// Handles both /horses/new and /horses/{id}/edit.
// Image + thumbnail handling is shared with stables, handlers and pets: includes/image_fields.php.
$user = require_approved();
$editing = isset($params[0]);

$c = ['name' => '', 'horse_id' => '', 'show_name' => '', 'stable_id' => null, 'breed' => '', 'sex' => '', 'height' => '', 'age' => '', 'coat' => '', 'genotype' => '',
      'personality' => '', 'other_info' => '', 'story' => '',
      'prestige' => null, 'prestige_min' => null, 'prestige_max' => null, 'prestige_label' => null, 'prestige_position' => null, 'prestige_rank' => null, 'image' => null, 'thumb' => null, 'thumb_source' => null, 'thumb_crop' => null, 'base_image' => null,
      'image_url' => null, 'thumb_source_url' => null, 'base_image_url' => null];
if ($editing) {
    $stmt = db()->prepare('SELECT * FROM characters WHERE id = ? AND user_id = ?');
    $stmt->execute([$params[0], $user['id']]);
    $c = $stmt->fetch() ?: not_found();
}
$saved = $c; // the row as stored, for cleaning up replaced files
// Older stories are plain text; this turns them into paragraphs for the editor.
$c['story'] = sanitize_literature((string) $c['story']);
$c['other_info'] = sanitize_literature((string) ($c['other_info'] ?? ''));
$links = $editing ? load_links($c['id']) : [];
$lineage = $editing ? load_lineage($c['id']) : [];
$foals = $editing ? load_foals($c['id']) : [];
$stables = user_stables($user['id']);
if (!$editing && isset($_GET['stable'])) {
    $c['stable_id'] = parse_stable_choice($_GET['stable'], $stables)[0]; // "Add a horse" from a stable page
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $limits = ['name' => 80, 'show_name' => 120, 'height' => 30, 'age' => 40, 'coat' => 200, 'genotype' => 300, 'personality' => 2000];
    $labels = ['coat' => 'Phenotype', 'show_name' => 'Show name']; // the coat column is labeled Phenotype
    foreach (['name', 'show_name', 'breed', 'sex', 'height', 'age', 'coat', 'genotype', 'personality'] as $field) {
        $c[$field] = trim((string) ($_POST[$field] ?? ''));
        if (isset($limits[$field]) && mb_strlen($c[$field]) > $limits[$field]) {
            $errors[] = ($labels[$field] ?? ucfirst($field)) . " can be at most {$limits[$field]} characters.";
        }
    }
    $c['story'] = sanitize_literature((string) ($_POST['story'] ?? ''));
    $c['other_info'] = sanitize_literature((string) ($_POST['other_info'] ?? ''));
    if ($c['other_info'] && mb_strlen(html_entity_decode(strip_tags($c['other_info']), ENT_QUOTES | ENT_HTML5)) > 10000) {
        $errors[] = 'Other can be at most 10,000 characters.';
    }
    if ($c['story'] && mb_strlen(html_entity_decode(strip_tags($c['story']), ENT_QUOTES | ENT_HTML5)) > 20000) {
        $errors[] = 'The story can be at most 20,000 characters.';
    }
    [$c['stable_id'], $stableError] = parse_stable_choice($_POST['stable_id'] ?? '', $stables);
    if ($stableError) $errors[] = $stableError;
    [$links, $linkErrors] = parse_link_rows($_POST['links'] ?? []);
    array_push($errors, ...$linkErrors);
    [$lineage, $lineageErrors] = parse_lineage($_POST['lineage'] ?? []);
    $siteHorses = site_horses_for_lineage($editing ? (int) $c['id'] : 0);
    $lineage = link_entries_to_site_horses($lineage, $siteHorses);
    array_push($errors, ...$lineageErrors);
    [$foals, $foalErrors] = parse_foal_rows($_POST['foals'] ?? []);
    $foals = link_entries_to_site_horses($foals, $siteHorses, withSex: true);
    array_push($errors, ...$foalErrors);
    [$prestige, $prestigeErrors] = parse_prestige($_POST);
    array_push($errors, ...$prestigeErrors);
    $c = array_merge($c, $prestige);
    // Keep what was typed when the form comes back with errors.
    foreach (['value' => 'prestige', 'min' => 'prestige_min', 'max' => 'prestige_max'] as $field => $column) {
        if ($prestigeErrors) $c[$column] = trim((string) ($_POST["prestige_$field"] ?? ''));
    }
    if ($c['name'] === '') $errors[] = 'Give the horse a name.';
    $c['horse_id'] = trim((string) ($_POST['horse_id'] ?? ''));
    if ($c['horse_id'] !== '') {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._#-]{0,39}$/', $c['horse_id'])) {
            $errors[] = 'The Horse ID can have up to 40 letters, numbers, dots, dashes, underscores or #, with no spaces.';
        } else {
            $taken = db()->prepare('SELECT name FROM characters WHERE horse_id = ? COLLATE NOCASE AND id != ?');
            $taken->execute([$c['horse_id'], $editing ? $c['id'] : 0]);
            if ($other = $taken->fetchColumn()) $errors[] = "The Horse ID {$c['horse_id']} is already used by $other.";
        }
    }
    if (!isset(breeds()[$c['breed']])) $errors[] = 'Choose a breed.';
    if ($c['sex'] !== '' && !in_array($c['sex'], SEXES, true)) $errors[] = 'Choose a valid sex.';

    // Base artwork: its own picture (uploaded or linked), shown by the toggle on the horse's page
    // (not part of the gallery, and with no thumbnail).
    $base = null;
    if (!$errors) {
        try {
            $base = read_picture(['mode' => 'base_mode', 'file' => 'base_image', 'url' => 'base_image_url', 'remove' => 'remove_base_image'],
                $saved['base_image'], $saved['base_image_url'], 'The base artwork');
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    $img = null;
    if (!$errors) {
        [$img, $imageErrors] = process_image_fields($saved);
        array_push($errors, ...$imageErrors);
    }
    if ($errors && $base && $base['new']) {
        delete_character_image($base['file']); // the form is shown again, so the upload isn't kept
    }

    if (!$errors) {
        $values = [$c['name'], $c['horse_id'] ?: null, $c['show_name'] ?: null, $c['stable_id'], $c['breed'], $c['sex'] ?: null, $c['height'] ?: null, $c['age'] ?: null, $c['coat'] ?: null,
                   $c['genotype'] ?: null, $c['personality'] ?: null, $c['story'] ?: null,
                   $img['image'], $img['thumb'], $img['thumb_source'], $img['thumb_crop'], $base['file']];
        if ($editing) {
            db()->prepare('UPDATE characters SET name = ?, horse_id = ?, show_name = ?, stable_id = ?, breed = ?, sex = ?, height = ?, age = ?, coat = ?, genotype = ?, personality = ?, story = ?,
                image = ?, thumb = ?, thumb_source = ?, thumb_crop = ?, base_image = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?')
                ->execute([...$values, $c['id'], $user['id']]);
            $id = $c['id'];
        } else {
            db()->prepare('INSERT INTO characters (name, horse_id, show_name, stable_id, breed, sex, height, age, coat, genotype, personality, story, image, thumb, thumb_source, thumb_crop, base_image, user_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$values, $user['id']]);
            $id = (int) db()->lastInsertId();
        }
        db()->prepare('UPDATE characters SET prestige = ?, prestige_min = ?, prestige_max = ?, prestige_label = ?, prestige_position = ?, prestige_rank = ?, other_info = ?,
            image_url = ?, thumb_source_url = ?, base_image_url = ? WHERE id = ?')
            ->execute([...array_values($prestige), $c['other_info'] ?: null, $img['image_url'], $img['thumb_source_url'], $base['url'], $id]);
        save_links($id, $links);
        save_lineage($id, $lineage);
        save_foals($id, $foals);
        audit($user, $editing ? 'edited' : 'added', 'horses', $id, $c['name']);
        cleanup_image_files($saved, $img);
        if ($saved['base_image'] !== $base['file']) delete_character_image($saved['base_image']);

        flash($c['name'] . ($editing ? ' was updated.' : ' was added.'));
        redirect('/horses/' . $id);
    }
}

$pageTitle = $editing ? 'Edit ' . $c['name'] : 'New Horse';
$siteHorses = site_horses_for_lineage($editing ? (int) $c['id'] : 0); // lineage name suggestions and autofill
?>
<section class="page-section">
	<h1 class="display page-title mb-4"><?= e($pageTitle) ?></h1>
	<div class="d-flex gap-3 mb-4 form-actions"><?php // also repeated under the form; the buttons submit the form by its id ?>
		<button class="btn-site" type="submit" form="horse-form"><?= $editing ? 'Save changes' : 'Add horse' ?></button>
		<a class="btn-site btn-ghost" href="<?= $editing ? '/horses/' . $c['id'] : '/horses' ?>">Cancel</a>
	</div>
	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>
	<form id="horse-form" method="post" enctype="multipart/form-data" class="form-card">
		<?= csrf_field() ?>
		<div class="row g-4">
			<div class="col-lg-7">
				<div class="row g-3">
					<div class="col-md-6">
						<label class="caps form-label" for="name">Name *</label>
						<input class="form-control" id="name" name="name" value="<?= e($c['name']) ?>" maxlength="80" required />
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="horse_id">Horse ID</label>
						<input class="form-control" id="horse_id" name="horse_id" value="<?= e($c['horse_id']) ?>" maxlength="40" placeholder="optional, e.g. 01 or ZP-0042" spellcheck="false" autocomplete="off" />
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="show_name">Show name</label>
						<input class="form-control" id="show_name" name="show_name" value="<?= e($c['show_name']) ?>" maxlength="120" placeholder="optional" />
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="breed">Breed *</label>
						<select class="form-select" id="breed" name="breed" required>
							<option value="">Choose…</option>
							<?php foreach (breeds() as $slug => $label): ?>
								<option value="<?= e($slug) ?>" <?= $slug === $c['breed'] ? 'selected' : '' ?>><?= e($label) ?></option>
							<?php endforeach ?>
						</select>
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="stable_id">Stable</label>
						<?= stable_select($stables, $c['stable_id'] !== null ? (int) $c['stable_id'] : null) ?>
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="sex">Sex</label>
						<select class="form-select" id="sex" name="sex">
							<option value="">—</option>
							<?php foreach (SEXES as $sex): ?>
								<option <?= $sex === $c['sex'] ? 'selected' : '' ?>><?= $sex ?></option>
							<?php endforeach ?>
						</select>
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="age">Age</label>
						<input class="form-control" id="age" name="age" value="<?= e($c['age']) ?>" maxlength="40" placeholder="e.g. 7 years" />
					</div>
					<div class="col-md-6">
						<label class="caps form-label" for="height">Height</label>
						<input class="form-control" id="height" name="height" value="<?= e($c['height'] ?? '') ?>" maxlength="30" placeholder="e.g. 16.2 hh" />
					</div>
					<div class="col-12">
						<label class="caps form-label" for="coat">Phenotype</label>
						<div class="input-group">
								<input class="form-control genotype" id="coat" name="coat" value="<?= e($c['coat']) ?>" maxlength="200" spellcheck="false" autocomplete="off" placeholder="e.g. Chestnut roan" />
								<button class="btn-icon btn-icon-input" type="button" data-copy="#coat" title="Copy phenotype" aria-label="Copy phenotype"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><rect x="8.5" y="8.5" width="11" height="11" rx="1.5"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></svg></button>
							</div>
					</div>
					<div class="col-12">
						<label class="caps form-label" for="genotype">Genotype</label>
						<div class="input-group">
							<input class="form-control genotype" id="genotype" name="genotype" value="<?= e($c['genotype']) ?>" maxlength="300" spellcheck="false" autocomplete="off" placeholder="e.g. Ee Aa nTO" />
							<button class="btn-icon btn-icon-input" type="button" data-copy="#genotype" title="Copy genotype" aria-label="Copy genotype"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"><rect x="8.5" y="8.5" width="11" height="11" rx="1.5"/><path d="M15.5 8.5V6a1.5 1.5 0 0 0-1.5-1.5H6A1.5 1.5 0 0 0 4.5 6v8A1.5 1.5 0 0 0 6 15.5h2.5"/></svg></button>
						</div>
					</div>
					<div class="col-12">
						<label class="caps form-label" for="personality">Personality</label>
						<textarea class="form-control" id="personality" name="personality" rows="3" maxlength="2000"><?= e($c['personality']) ?></textarea>
					</div>
					<div class="col-12 editor-short">
						<label class="caps form-label" for="other_info">Other</label>
						<p class="form-text mt-0">Anything else, with formatting. Shown under Personality; leave it empty to hide it.</p>
						<?php $editorName = 'other_info'; $editorLabel = 'Other'; $editorValue = $c['other_info']; require __DIR__ . '/../_rich_editor.php'; ?>
					</div>
					<div class="col-12">
						<label class="caps form-label" for="story">Story &amp; background</label>
						<?php $editorName = 'story'; $editorLabel = 'Story and background'; $editorValue = $c['story']; require __DIR__ . '/../_rich_editor.php'; ?>
					</div>
					<div class="col-12">
						<div class="caps form-label">Links</div>
						<p class="form-text mt-0">External pages for this horse (Toyhouse, a gallery, a lineage page…). They show under the image.</p>
						<div class="link-rows" data-link-rows data-max="<?= LINKS_MAX ?>">
							<?php foreach ([...$links, ['title' => '', 'url' => '']] as $i => $link): ?>
								<div class="link-row">
									<input class="form-control" name="links[<?= $i ?>][title]" value="<?= e($link['title']) ?>" maxlength="80" placeholder="Title" aria-label="Link title" />
									<input class="form-control" name="links[<?= $i ?>][url]" value="<?= e($link['url']) ?>" maxlength="500" placeholder="https://…" aria-label="Link address" inputmode="url" />
									<button class="btn-site btn-ghost link-remove" type="button" aria-label="Remove this link">×</button>
								</div>
							<?php endforeach ?>
						</div>
						<button class="btn-site btn-sm btn-ghost mt-2 link-add" type="button">+ Add link</button>
					</div>

					<div class="col-12">
						<?php $hasPrestige = ($c['prestige'] ?? null) !== null && $c['prestige'] !== ''; ?>
						<details class="form-section" <?= $hasPrestige ? 'open' : '' ?>>
							<summary class="caps form-label">Prestige</summary>
							<p class="form-text mt-0">A progress bar at the top of the horse's info. The bar fills from the minimum to the maximum. Leave Prestige empty to hide it.</p>
							<div class="row g-3 prestige-fields">
								<div class="col-sm-4">
									<label class="caps form-label" for="prestige_value">Prestige</label>
									<input class="form-control" id="prestige_value" name="prestige_value" value="<?= e((string) ($c['prestige'] ?? '')) ?>" inputmode="numeric" placeholder="e.g. 400" />
								</div>
								<div class="col-6 col-sm-4">
									<label class="caps form-label" for="prestige_min">Minimum</label>
									<input class="form-control" id="prestige_min" name="prestige_min" value="<?= e((string) ($c['prestige_min'] ?? '0')) ?>" inputmode="numeric" placeholder="0" />
								</div>
								<div class="col-6 col-sm-4">
									<label class="caps form-label" for="prestige_max">Maximum</label>
									<input class="form-control" id="prestige_max" name="prestige_max" value="<?= e((string) ($c['prestige_max'] ?? '1000')) ?>" inputmode="numeric" placeholder="e.g. 1000" />
								</div>
								<div class="col-sm-4">
									<label class="caps form-label" for="prestige_label">Name</label>
									<input class="form-control" id="prestige_label" name="prestige_label" value="<?= e($c['prestige_label'] ?? 'XP') ?>" maxlength="20" placeholder="e.g. XP or Level" />
								</div>
								<div class="col-sm-8">
									<label class="caps form-label" for="prestige_position">Position</label>
									<select class="form-select" id="prestige_position" name="prestige_position">
										<?php foreach (PRESTIGE_LABEL_POSITIONS as $key => $label): ?>
											<option value="<?= $key ?>" <?= ($c['prestige_position'] ?? 'suffix') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
										<?php endforeach ?>
									</select>
								</div>
								<div class="col-12">
									<label class="caps form-label" for="prestige_rank">Rank</label>
									<input class="form-control" id="prestige_rank" name="prestige_rank" value="<?= e($c['prestige_rank'] ?? '') ?>" maxlength="60" placeholder="optional, e.g. Noble Merit" />
									<div class="form-text">Shown in parentheses after the prestige: 400 XP (Noble Merit).</div>
								</div>
							</div>
						</details>
					</div>

					<div class="col-12">
						<details class="form-section" <?= $lineage ? 'open' : '' ?>>
							<summary class="caps form-label">Lineage</summary>
							<p class="form-text mt-0">Up to three generations. Type a name, ID or show name to pick a horse from this site: it links to their page, and their genetics and known ancestors fill in. Any other name can link anywhere. Phenotype and genotype show when you hover a name on the pedigree.</p>
							<?php // Name suggestions: picking a horse on this site fills its link, genetics and ancestors (horse-form.js). ?>
							<datalist id="site-horses">
								<?php foreach ($siteHorses as $h): ?>
									<option value="<?= e($h['name']) ?>" label="<?= e(implode(' · ', array_filter([$h['horse_id'] ? '#' . $h['horse_id'] : null, $h['show_name'], $h['breed_name']]))) ?>"></option>
								<?php endforeach ?>
							</datalist>
							<script type="application/json" id="site-horses-data"><?= json_encode($siteHorses, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
							<p class="form-text lineage-filled" data-lineage-note hidden role="status"></p>
							<div class="lineage-fields">
								<?php foreach (LINEAGE_SLOTS as $slot): ?>
									<?php $entry = $lineage[$slot] ?? []; $relation = e(lineage_relation($slot)); ?>
									<div class="lineage-field gen-<?= strlen($slot) ?><?= in_array($slot, ['s', 'd'], true) ? ' lineage-side' : '' ?>">
										<label class="lineage-code caps" for="lineage-<?= $slot ?>" title="<?= e(lineage_relation($slot)) ?>"><?= lineage_label($slot) ?></label>
										<input class="form-control lineage-name" list="site-horses" autocomplete="off" data-slot="<?= $slot ?>" id="lineage-<?= $slot ?>" name="lineage[<?= $slot ?>][name]" value="<?= e($entry['name'] ?? 'Unknown') ?>" maxlength="80" placeholder="<?= $relation ?>" />
										<input class="form-control" name="lineage[<?= $slot ?>][url]" value="<?= e($entry['url'] ?? '') ?>" maxlength="500" placeholder="Link (optional)" inputmode="url" aria-label="<?= $relation ?> link" />
										<input class="form-control" name="lineage[<?= $slot ?>][phenotype]" value="<?= e($entry['phenotype'] ?? '') ?>" maxlength="200" placeholder="Phenotype (optional)" aria-label="<?= $relation ?> phenotype" />
										<input class="form-control genotype" name="lineage[<?= $slot ?>][genotype]" value="<?= e($entry['genotype'] ?? '') ?>" maxlength="300" placeholder="Genotype (optional)" aria-label="<?= $relation ?> genotype" />
									</div>
								<?php endforeach ?>
							</div>
						</details>
					</div>

					<div class="col-12">
						<details class="form-section" <?= $foals ? 'open' : '' ?>>
							<summary class="caps form-label">Foals<?= $foals ? ' (' . count($foals) . ')' : '' ?></summary>
							<p class="form-text mt-0">Add as many as you like. Type a foal's name, ID or show name to pick a horse from this site: its page, sex and genetics fill in. Phenotype and genotype show when someone hovers over the foal.</p>
							<div class="foal-rows" data-foal-rows>
								<?php foreach ([...$foals, ['name' => '', 'sex' => '', 'url' => '', 'phenotype' => '', 'genotype' => '']] as $i => $foal): ?>
									<div class="foal-row">
										<input class="form-control foal-name" list="site-horses" autocomplete="off" name="foals[<?= $i ?>][name]" value="<?= e($foal['name']) ?>" maxlength="80" placeholder="Foal name" aria-label="Foal name" />
										<select class="form-select" name="foals[<?= $i ?>][sex]" aria-label="Foal sex">
											<option value="">Sex</option>
											<?php foreach (SEXES as $sex): ?>
												<option <?= $sex === ($foal['sex'] ?? '') ? 'selected' : '' ?>><?= $sex ?></option>
											<?php endforeach ?>
										</select>
										<input class="form-control" name="foals[<?= $i ?>][url]" value="<?= e($foal['url'] ?? '') ?>" maxlength="500" placeholder="Link (optional)" inputmode="url" aria-label="Foal link" />
										<input class="form-control genotype" name="foals[<?= $i ?>][phenotype]" value="<?= e($foal['phenotype'] ?? '') ?>" maxlength="200" placeholder="Phenotype" spellcheck="false" aria-label="Foal phenotype" />
										<input class="form-control genotype" name="foals[<?= $i ?>][genotype]" value="<?= e($foal['genotype'] ?? '') ?>" maxlength="300" placeholder="Genotype" spellcheck="false" aria-label="Foal genotype" />
										<button class="btn-site btn-ghost foal-remove" type="button" aria-label="Remove this foal">×</button>
									</div>
								<?php endforeach ?>
							</div>
							<button class="btn-site btn-sm btn-ghost mt-2 foal-add" type="button">+ Add foal</button>
						</details>
					</div>
				</div>
			</div>

			<div class="col-lg-5">
				<?php require __DIR__ . '/../_image_fields.php'; ?>

				<div class="base-art-field mt-4">
					<div class="caps form-label">Base artwork</div>
					<div class="form-text mt-0 mb-2">Optional. The base the art was made from; a toggle on the horse's page switches to it. It isn't added to the gallery.</div>
					<?php if ($currentBase = picture_src($saved['base_image'], $saved['base_image_url'])): ?>
						<div class="base-art-current mb-2">
							<img src="<?= e($currentBase) ?>" alt="Current base artwork" referrerpolicy="no-referrer" />
						</div>
					<?php endif ?>
					<?= picture_input(['mode' => 'base_mode', 'file' => 'base_image', 'url' => 'base_image_url', 'remove' => 'remove_base_image',
					    'label' => 'Base artwork', 'remove_label' => 'Remove the base artwork'], $saved['base_image'], $saved['base_image_url']) ?>
				</div>
			</div>
		</div>
	</form>
	<div class="d-flex gap-3 mt-4 form-actions">
		<button class="btn-site" type="submit" form="horse-form"><?= $editing ? 'Save changes' : 'Add horse' ?></button>
		<a class="btn-site btn-ghost" href="<?= $editing ? '/horses/' . $c['id'] : '/horses' ?>">Cancel</a>
	</div>
</section>
<script src="<?= asset('/static/js/horse-form.js') ?>" defer></script>
<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
