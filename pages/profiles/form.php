<?php
// /stables/new, /stables/{id}/edit (and the same for handlers and pets).
$user = require_approved();
$slug = $params[0];
$type = PROFILE_TYPES[$slug];
$t = $type['table'];
$editing = isset($params[1]);

$p = ['name' => '', 'stable_id' => null, 'image' => null, 'image_url' => null, 'thumb' => null, 'thumb_source' => null, 'thumb_source_url' => null, 'thumb_crop' => null]
    + array_fill_keys(profile_field_columns($type), '') + ['banner_image' => null, 'banner_image_url' => null, 'banner_crop' => null];
if ($editing) {
    $stmt = db()->prepare("SELECT * FROM $t WHERE id = ? AND user_id = ?");
    $stmt->execute([$params[1], $user['id']]);
    $p = $stmt->fetch() ?: not_found();
}
$saved = $p;
// Older bios and descriptions are plain text; this turns them into paragraphs for the editor.
foreach ($type['fields'] as $field => $def) {
    if ($def['type'] === 'rich') $p[$field] = sanitize_literature((string) $p[$field]);
}
$stables = $type['in_stable'] ? user_stables($user['id']) : [];
$linkOwner = $type['links'] ?? null;
$extras = $editing ? load_profile_images($slug, (int) $p['id']) : []; // "More images" (includes/profile_images.php)
$links = $linkOwner && $editing ? load_links($p['id'], $linkOwner) : [];
if (!$editing && $type['in_stable'] && isset($_GET['stable'])) {
    $p['stable_id'] = parse_stable_choice($_GET['stable'], $stables)[0]; // "Add handler" from a stable page
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    [$p, $fieldErrors] = parse_profile_fields($type, $p, $_POST, $editing ? (int) $p['id'] : 0);
    if (!empty($type['name_from_parts'])) {
        // Handlers: the name shown everywhere is "First Middle Last".
        $parts = array_filter(array_map(fn($f) => trim((string) $p[$f]), array_keys(array_filter($type['fields'], fn($d) => ($d['part'] ?? null) === 'name'))), 'strlen');
        $p['name'] = implode(' ', $parts);
        if (trim((string) $p['first_name']) === '') $errors[] = 'Give the ' . $type['one'] . ' a first name.';
    } else {
        $p['name'] = trim((string) ($_POST['name'] ?? ''));
        if ($p['name'] === '') $errors[] = 'Give the ' . $type['one'] . ' a name.';
        if (mb_strlen($p['name']) > 80) $errors[] = 'Name can be at most 80 characters.';
    }
    array_push($errors, ...$fieldErrors);
    if ($linkOwner) {
        [$links, $linkErrors] = parse_link_rows($_POST['links'] ?? []);
        array_push($errors, ...$linkErrors);
    }
    if ($type['in_stable']) {
        [$p['stable_id'], $stableError] = parse_stable_choice($_POST['stable_id'] ?? '', $stables);
        if ($stableError) $errors[] = $stableError;
    }

    // More images: new uploads are saved now and deleted again if the form comes back with errors.
    $extraRows = $extraRemoved = $extraNew = [];
    if (!$errors) {
        [$extraRows, $extraRemoved, $extraNew, $extraErrors] = parse_profile_images($extras);
        array_push($errors, ...$extraErrors);
    }

    // Stables: the banner, uploaded or linked (no thumbnail).
    $banner = null;
    if (!$errors && !empty($type['banner'])) {
        try {
            $banner = read_picture(['mode' => 'banner_mode', 'file' => 'banner_image', 'url' => 'banner_image_url', 'remove' => 'remove_banner'],
                $saved['banner_image'], $saved['banner_image_url'], 'The banner');
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage();
        }
    }

    $img = null;
    if (!$errors) {
        [$img, $imageErrors] = process_image_fields($saved);
        array_push($errors, ...$imageErrors);
    }
    if ($errors) { // the form is shown again, so new uploads aren't kept
        if ($banner && $banner['new']) delete_character_image($banner['file']);
        array_map('delete_character_image', $extraNew);
    }

    if (!$errors) {
        // Column names come from PROFILE_TYPES (code), never from the request.
        $columns = ['name', ...profile_field_columns($type), ...($type['in_stable'] ? ['stable_id'] : []), ...IMAGE_COLUMNS];
        $values = [];
        foreach ($columns as $col) {
            $values[] = in_array($col, IMAGE_COLUMNS, true) ? $img[$col] : (($p[$col] ?? '') === '' ? null : $p[$col]);
        }
        if ($banner) {
            // The cropper always posts banner_crop ('' = centered); without JavaScript keep the
            // saved crop unless the picture changed.
            $bannerCrop = isset($_POST['banner_crop']) ? parse_banner_crop((string) $_POST['banner_crop']) : ($banner['changed'] ? null : $saved['banner_crop']);
            if (!$banner['file'] && !$banner['url']) $bannerCrop = null;
            array_push($columns, 'banner_image', 'banner_image_url', 'banner_crop');
            array_push($values, $banner['file'], $banner['url'], $bannerCrop);
        }
        $values[0] = $p['name'];
        if ($editing) {
            $set = implode(', ', array_map(fn($c) => "$c = ?", $columns));
            db()->prepare("UPDATE $t SET $set, updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?")
                ->execute([...$values, $p['id'], $user['id']]);
            $id = $p['id'];
        } else {
            $cols = implode(', ', [...$columns, 'user_id']);
            $marks = implode(', ', array_fill(0, count($columns) + 1, '?'));
            db()->prepare("INSERT INTO $t ($cols) VALUES ($marks)")->execute([...$values, $user['id']]);
            $id = (int) db()->lastInsertId();
        }
        if ($linkOwner) save_links($id, $links, $linkOwner);
        save_profile_images($slug, $id, $extraRows, $extraRemoved);
        audit($user, $editing ? 'edited' : 'added', $slug, $id, $p['name']);
        cleanup_image_files($saved, $img);
        if ($banner && $saved['banner_image'] !== $banner['file']) delete_character_image($saved['banner_image']);
        flash($p['name'] . ($editing ? ' was updated.' : ' was added.'));
        redirect("/$slug/$id");
    }
}
$pageTitle = $editing ? 'Edit ' . $p['name'] : ($type['new_title'] ?? 'New ' . ucfirst($type['one']));
?>
<section class="page-section">
	<h1 class="display page-title mb-4"><?= e($pageTitle) ?></h1>
	<div class="d-flex gap-3 mb-4 form-actions"><?php // also repeated under the form; the buttons submit the form by its id ?>
		<button class="btn-site" type="submit" form="profile-form"><?= $editing ? 'Save changes' : 'Add ' . e($type['one']) ?></button>
		<a class="btn-site btn-ghost" href="<?= $editing ? "/$slug/{$p['id']}" : "/$slug" ?>">Cancel</a>
	</div>
	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>
	<form id="profile-form" method="post" enctype="multipart/form-data" class="form-card">
		<?= csrf_field() ?>
		<div class="row g-4">
			<div class="col-lg-7">
				<div class="row g-3">
					<?php $fromParts = !empty($type['name_from_parts']); $stableShown = !$type['in_stable']; ?>
					<?php $stableField = function () use ($stables, $p) { ?>
						<label class="caps form-label" for="stable_id">Stable</label>
						<?= stable_select($stables, $p['stable_id'] !== null ? (int) $p['stable_id'] : null) ?>
					<?php }; ?>
					<?php if (!$fromParts): ?>
						<div class="col-md-<?= $type['in_stable'] ? 6 : 12 ?>">
							<label class="caps form-label" for="name">Name *</label>
							<input class="form-control" id="name" name="name" value="<?= e($p['name']) ?>" maxlength="80" required />
						</div>
						<?php if (!$stableShown): $stableShown = true; ?><div class="col-md-6"><?php $stableField() ?></div><?php endif ?>
					<?php endif ?>
					<?php foreach ($type['fields'] as $field => $def): ?>
						<?php if (!$stableShown && ($def['part'] ?? null) !== 'name'): $stableShown = true; // after the name parts ?>
							<div class="col-12"><?php $stableField() ?></div>
						<?php endif ?>
						<div class="col-md-<?= $def['col'] ?? 12 ?>">
							<?php if ($def['type'] === 'rich'): ?>
								<label class="caps form-label" for="<?= $field ?>"><?= e($def['label']) ?></label>
								<?php $editorName = $field; $editorLabel = $def['label']; $editorValue = $p[$field]; require __DIR__ . '/../_rich_editor.php'; ?>
							<?php elseif ($def['type'] === 'select'): ?>
								<label class="caps form-label" for="<?= $field ?>"><?= e($def['label']) ?></label>
								<select class="form-select" id="<?= $field ?>" name="<?= $field ?>">
									<option value="">—</option>
									<?php foreach ($def['options'] as $value => $label): ?>
										<option value="<?= e($value) ?>" <?= ($p[$field] ?? '') === $value ? 'selected' : '' ?>><?= e($label) ?></option>
									<?php endforeach ?>
								</select>
							<?php elseif ($def['type'] === 'handler'): ?>
								<label class="caps form-label" for="<?= $field ?>"><?= e($def['label']) ?></label>
								<?= handler_select($field, $def['label'], $p[$field] ?? null, (int) $user['id']) ?>
							<?php elseif ($def['type'] === 'relationship'): ?>
								<?php $partnerOptions = partner_options($editing ? (int) $p['id'] : 0); ?>
								<div class="row g-3" data-relationship>
									<div class="col-md-6">
										<label class="caps form-label" for="<?= $field ?>"><?= e($def['label']) ?></label>
										<select class="form-select" id="<?= $field ?>" name="<?= $field ?>">
											<option value="">—</option>
											<?php foreach (RELATIONSHIP_STATUSES as $value => $label): ?>
												<option value="<?= $value ?>" <?= $p[$field] === $value ? 'selected' : '' ?>><?= $label ?></option>
											<?php endforeach ?>
										</select>
									</div>
									<div class="col-md-6" data-partner <?= in_array($p[$field], ['', null, 'single'], true) ? 'hidden' : '' ?>>
										<label class="caps form-label" for="partner_name">Partner</label>
										<input class="form-control" id="partner_name" name="partner_name" value="<?= e($p['partner_name'] ?? '') ?>" maxlength="80" list="site-handlers" autocomplete="off" placeholder="Name" />
										<datalist id="site-handlers">
											<?php foreach ($partnerOptions as $h): ?>
												<option value="<?= e($h['name']) ?>"><?= e($h['stable'] ?? '') ?></option>
											<?php endforeach ?>
										</datalist>
										<div class="form-text">Optional. A handler on this site is linked to their page.</div>
									</div>
								</div>
							<?php else: ?>
								<?php $required = $fromParts && $field === 'first_name'; ?>
								<label class="caps form-label" for="<?= $field ?>"><?= e($def['label']) ?><?= $required ? ' *' : '' ?></label>
								<input class="form-control" id="<?= $field ?>" name="<?= $field ?>" value="<?= e($p[$field] ?? '') ?>" maxlength="<?= $def['max'] ?>" placeholder="<?= e($def['placeholder'] ?? '') ?>"<?= $required ? ' required' : '' ?><?= isset($def['abbr_of']) ? ' data-abbr-of="' . $def['abbr_of'] . '"' : '' ?> />
							<?php endif ?>
						</div>
					<?php endforeach ?>
					<?php if ($linkOwner): ?>
						<div class="col-12">
							<div class="caps form-label">Links</div>
							<p class="form-text mt-0">External pages for this <?= e($type['one']) ?> (Toyhouse, a gallery, a reference sheet…). They show under the image.</p>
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
					<?php endif ?>
				</div>
			</div>
			<div class="col-lg-5">
				<?php if (!empty($type['banner'])): ?>
					<div class="mb-4">
						<div class="caps form-label">Banner</div>
						<div class="form-text mt-0 mb-2">Optional. A wide picture across the top of the page (about 3 times as wide as it is tall looks best).</div>
						<?= picture_input(['mode' => 'banner_mode', 'file' => 'banner_image', 'url' => 'banner_image_url', 'remove' => 'remove_banner',
						    'label' => 'Banner', 'remove_label' => 'Remove the banner', 'preview' => false], $saved['banner_image'], $saved['banner_image_url']) ?>
						<?php // Optional crop, with previews of the page banner and the stables list card (static/js/banner-crop.js). ?>
						<div class="banner-cropper mt-3 is-empty" data-banner-cropper
							data-src="<?= e(picture_src($saved['banner_image'], $saved['banner_image_url']) ?? '') ?>"
							data-crop="<?= e((string) ($saved['banner_crop'] ?? '')) ?>">
							<div class="caps form-label">On the stable's page</div>
							<div class="banner-crop-frame" tabindex="0" role="application" aria-label="Banner crop. Drag or use the arrow keys to move the picture; use the zoom slider to resize it.">
								<img alt="" draggable="false" referrerpolicy="no-referrer" />
							</div>
							<div class="crop-controls">
								<label class="caps" for="banner_zoom">Zoom</label>
								<input type="range" class="form-range" id="banner_zoom" min="1" max="4" step="0.01" value="1" />
								<button type="button" class="btn-site btn-sm btn-ghost" data-banner-reset>Center</button>
							</div>
							<div class="form-text">Optional: drag the picture to choose what shows. Without it, the middle shows.</div>
							<div class="caps form-label mt-3">On the stables list</div>
							<div class="stable-card has-image banner-card-preview" aria-hidden="true">
								<img class="stable-card-bg" alt="" referrerpolicy="no-referrer" />
								<span class="stable-card-text">
									<span class="stable-card-name" data-banner-card-name><?= e($p['name'] ?: 'Stable name') ?></span>
									<span class="stable-card-facility" data-banner-card-facility><?= e($p['facility'] ?? '') ?></span>
								</span>
							</div>
							<input type="hidden" name="banner_crop" value="<?= e((string) ($saved['banner_crop'] ?? '')) ?>" />
						</div>
						<script src="<?= asset('/static/js/banner-crop.js') ?>" defer></script>
					</div>
				<?php endif ?>
				<?php require __DIR__ . '/../_image_fields.php'; ?>

				<div class="more-images mt-4">
					<div class="caps form-label">More images</div>
					<div class="form-text mt-0 mb-2">Optional, up to <?= PROFILE_IMAGES_MAX ?>. They show in a row under the main image<?= !empty($type['banner']) ? ' (the banner is separate)' : '' ?>; clicking one shows it large.</div>
					<?php if ($extras): ?>
						<ul class="extra-images">
							<?php foreach ($extras as $x): $in = $_POST['extra'][$x['id']] ?? null; ?>
								<li class="extra-image">
									<img src="<?= e(picture_src($x['image'], $x['image_url'])) ?>" alt="" referrerpolicy="no-referrer" />
									<div class="extra-fields">
										<input class="form-control" name="extra[<?= (int) $x['id'] ?>][caption]" value="<?= e($in['caption'] ?? $x['caption'] ?? '') ?>" maxlength="200" placeholder="Caption (optional)" aria-label="Caption" />
										<div class="form-check">
											<input class="form-check-input" type="checkbox" id="extra-remove-<?= (int) $x['id'] ?>" name="extra[<?= (int) $x['id'] ?>][remove]" value="1" <?= !empty($in['remove']) ? 'checked' : '' ?> />
											<label class="form-check-label" for="extra-remove-<?= (int) $x['id'] ?>">Remove<?= $x['image_url'] ? ' (linked)' : '' ?></label>
										</div>
									</div>
								</li>
							<?php endforeach ?>
						</ul>
					<?php endif ?>
					<label class="form-label small mb-1" for="extra_files">Upload images</label>
					<input class="form-control" type="file" id="extra_files" name="extra_files[]" multiple accept="image/jpeg,image/png,image/webp,image/gif" />
					<div class="form-text mb-3">JPG, PNG, WebP or GIF, up to 5 MB each. You can choose several at once.</div>
					<label class="form-label small mb-1" for="extra_url_0">Or link images</label>
					<div data-extra-urls>
						<?php foreach ([...array_filter(array_map('trim', (array) ($_POST['extra_urls'] ?? []))), ''] as $i => $url): ?>
							<input class="form-control mb-2" id="extra_url_<?= $i ?>" name="extra_urls[]" value="<?= e($url) ?>" maxlength="<?= IMAGE_URL_MAX ?>" placeholder="https://…/picture.png" inputmode="url" aria-label="Image link" />
						<?php endforeach ?>
					</div>
					<button class="btn-site btn-sm btn-ghost" type="button" data-add-extra-url>+ Another link</button>
					<div class="form-text mt-1">Links are shown from their own site and take up no space here.</div>
				</div>
			</div>
		</div>
	</form>
	<div class="d-flex gap-3 mt-4 form-actions">
		<button class="btn-site" type="submit" form="profile-form"><?= $editing ? 'Save changes' : 'Add ' . e($type['one']) ?></button>
		<a class="btn-site btn-ghost" href="<?= $editing ? "/$slug/{$p['id']}" : "/$slug" ?>">Cancel</a>
	</div>
</section>
<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
<?php if ($linkOwner): ?><script src="<?= asset('/static/js/horse-form.js') ?>" defer></script><?php endif ?>
<script>
	// More images: another empty link box.
	document.querySelector('[data-add-extra-url]')?.addEventListener('click', () => {
		const list = document.querySelector('[data-extra-urls]');
		const input = list.lastElementChild.cloneNode();
		input.value = '';
		input.id = '';
		list.append(input);
		input.focus();
	});
	// Relationship status: the Partner field only shows for a status other than Single.
	document.querySelectorAll('[data-relationship]').forEach((box) => {
		const status = box.querySelector('select');
		const update = () => { box.querySelector('[data-partner]').hidden = ['', 'single'].includes(status.value); };
		status.addEventListener('change', update);
	});
</script>
