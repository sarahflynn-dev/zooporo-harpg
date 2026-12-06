<?php
// Handles /gallery/new and /gallery/{id}/edit. A piece needs a title and at least one of:
// an image (uploaded or linked) or literature.
$user = require_approved();
$editing = isset($params[0]);

$a = ['title' => '', 'image' => null, 'thumb' => null, 'thumb_source' => null, 'thumb_source_url' => null, 'thumb_crop' => null, 'image_url' => null, 'literature' => null];
if ($editing) {
    $stmt = db()->prepare('SELECT * FROM artworks WHERE id = ? AND user_id = ?');
    $stmt->execute([$params[0], $user['id']]);
    $a = $stmt->fetch() ?: not_found();
}
$saved = $a; // the row as stored, for cleaning up replaced files
$subjectOptions = subject_options();
$links = $editing ? load_links($a['id'], 'artwork') : [];
$subjects = $editing ? load_subjects($a['id']) : array_fill_keys(array_keys(SUBJECT_TYPES), []);

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $a['title'] = trim((string) ($_POST['title'] ?? ''));
    if ($a['title'] === '') $errors[] = 'Give the piece a title.';
    if (mb_strlen($a['title']) > 150) $errors[] = 'The title can be at most 150 characters.';
    $a['literature'] = sanitize_literature((string) ($_POST['literature'] ?? ''));
    [$links, $linkErrors] = parse_link_rows($_POST['links'] ?? []);
    array_push($errors, ...$linkErrors);
    [$subjects, $subjectErrors] = parse_subject_rows($_POST['subjects'] ?? [], $subjectOptions);
    array_push($errors, ...$subjectErrors);

    // The image is uploaded or linked; either way its thumbnail is a file here.
    $img = null;
    if (!$errors) {
        [$img, $imageErrors] = process_image_fields($saved);
        array_push($errors, ...$imageErrors);
    }
    if (!$errors && !$img['image'] && !$img['image_url'] && !$a['literature']) {
        $errors[] = 'Add an image (upload or link), some literature, or both.';
        discard_new_image_files($saved, $img);
    }

    if (!$errors) {
        $values = [$a['title'], $img['image'], $img['thumb'], $img['thumb_source'], $img['thumb_source_url'], $img['thumb_crop'], $img['image_url'], $a['literature']];
        if ($editing) {
            db()->prepare('UPDATE artworks SET title = ?, image = ?, thumb = ?, thumb_source = ?, thumb_source_url = ?, thumb_crop = ?, image_url = ?, literature = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?')->execute([...$values, $a['id'], $user['id']]);
            $id = $a['id'];
        } else {
            db()->prepare('INSERT INTO artworks (title, image, thumb, thumb_source, thumb_source_url, thumb_crop, image_url, literature, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$values, $user['id']]);
            $id = (int) db()->lastInsertId();
        }
        save_subjects($id, $subjects);
        save_links($id, $links, 'artwork');
        audit($user, $editing ? 'edited' : 'added', 'gallery', $id, $a['title']);
        cleanup_image_files($saved, $img);
        flash($a['title'] . ($editing ? ' was updated.' : ' was added to the gallery.'));
        redirect('/gallery/' . $id);
    }
}

$pageTitle = $editing ? 'Edit ' . $a['title'] : 'Add to the gallery';
?>
<section class="page-section">
	<h1 class="display page-title mb-4"><?= e($pageTitle) ?></h1>
	<div class="d-flex gap-3 mb-4 form-actions"><?php // also repeated under the form; the buttons submit the form by its id ?>
		<button class="btn-site" type="submit" form="gallery-form"><?= $editing ? 'Save changes' : 'Add to gallery' ?></button>
		<a class="btn-site btn-ghost" href="<?= $editing ? '/gallery/' . $a['id'] : '/gallery' ?>">Cancel</a>
	</div>
	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>
	<form id="gallery-form" method="post" enctype="multipart/form-data" class="form-card" data-gallery-form>
		<?= csrf_field() ?>
		<div class="row g-4">
			<div class="col-lg-7">
				<label class="caps form-label" for="title">Title *</label>
				<input class="form-control mb-4" id="title" name="title" value="<?= e($a['title']) ?>" maxlength="150" required />

				<label class="caps form-label" for="literature">Literature</label>
				<p class="form-text mt-0">Optional, with no length limit. A piece needs an image, literature, or both.</p>
				<?php $editorName = 'literature'; $editorLabel = 'Literature'; $editorValue = $a['literature']; require __DIR__ . '/../_rich_editor.php'; ?>

				<div class="caps form-label mt-4">Links</div>
				<p class="form-text mt-0">Optional. External pages for this piece (the original post, a Toyhouse page, a commission listing…), each with its own name. They show under the image.</p>
				<div class="link-rows" data-link-rows data-max="<?= LINKS_MAX ?>">
					<?php foreach ([...$links, ['title' => '', 'url' => '']] as $i => $link): ?>
						<div class="link-row">
							<input class="form-control" name="links[<?= $i ?>][title]" value="<?= e($link['title']) ?>" maxlength="80" placeholder="Link name" aria-label="Link name" />
							<input class="form-control" name="links[<?= $i ?>][url]" value="<?= e($link['url']) ?>" maxlength="500" placeholder="https://…" aria-label="Link address" inputmode="url" />
							<button class="btn-site btn-ghost link-remove" type="button" aria-label="Remove this link">×</button>
						</div>
					<?php endforeach ?>
				</div>
				<button class="btn-site btn-sm btn-ghost mt-2 link-add" type="button">+ Add link</button>
			</div>

			<div class="col-lg-5">
				<?php $imageHelp = 'Leave it empty for literature only.'; require __DIR__ . '/../_image_fields.php'; ?>

				<div class="featuring mt-5">
					<div class="caps form-label">Featuring</div>
					<p class="form-text mt-0">The horses, handlers and pets in this piece, and how each is drawn.</p>
					<?php foreach (SUBJECT_TYPES as $type => $def): ?>
						<div class="subject-group" data-subject-rows data-max="<?= SUBJECTS_MAX ?>">
							<div class="caps subject-heading"><?= $def['title'] ?></div>
							<?php if (!$subjectOptions[$type]): ?>
								<p class="form-text my-1">No <?= strtolower($def['title']) ?> have been added to the site yet.</p>
							<?php else: ?>
								<div class="subject-rows">
									<?php foreach ([...$subjects[$type], ['id' => 0, 'framing' => 'fullbody']] as $i => $row): ?>
										<div class="subject-row">
											<select class="form-select" name="subjects[<?= $type ?>][<?= $i ?>][id]" aria-label="<?= ucfirst($def['one']) ?>">
												<option value="">Choose a <?= $def['one'] ?>…</option>
												<?php foreach ($subjectOptions[$type] as $id => $label): ?>
													<option value="<?= $id ?>" <?= $id === $row['id'] ? 'selected' : '' ?>><?= e($label) ?></option>
												<?php endforeach ?>
											</select>
											<select class="form-select" name="subjects[<?= $type ?>][<?= $i ?>][framing]" aria-label="Framing">
												<?php foreach (FRAMINGS as $key => $label): ?>
													<option value="<?= $key ?>" <?= $key === $row['framing'] ? 'selected' : '' ?>><?= $label ?></option>
												<?php endforeach ?>
											</select>
											<button class="btn-site btn-ghost subject-remove" type="button" aria-label="Remove">×</button>
										</div>
									<?php endforeach ?>
								</div>
								<button class="btn-site btn-sm btn-ghost subject-add" type="button" hidden>+ Add <?= $def['one'] ?></button>
							<?php endif ?>
						</div>
					<?php endforeach ?>
				</div>
			</div>
		</div>
	</form>
	<div class="d-flex gap-3 mt-4 form-actions">
		<button class="btn-site" type="submit" form="gallery-form"><?= $editing ? 'Save changes' : 'Add to gallery' ?></button>
		<a class="btn-site btn-ghost" href="<?= $editing ? '/gallery/' . $a['id'] : '/gallery' ?>">Cancel</a>
	</div>
</section>
<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
<script src="<?= asset('/static/js/horse-form.js') ?>" defer></script>
