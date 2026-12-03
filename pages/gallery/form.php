<?php
// Handles /gallery/new and /gallery/{id}/edit. A piece needs a title and at least one of:
// an image (uploaded or linked) or literature.
$user = require_approved();
$editing = isset($params[0]);

$a = ['title' => '', 'image' => null, 'thumb' => null, 'thumb_source' => null, 'thumb_crop' => null, 'image_url' => null, 'literature' => null];
if ($editing) {
    $stmt = db()->prepare('SELECT * FROM artworks WHERE id = ? AND user_id = ?');
    $stmt->execute([$params[0], $user['id']]);
    $a = $stmt->fetch() ?: not_found();
}
$saved = $a; // the row as stored, for cleaning up replaced files
$mode = $a['image_url'] ? 'link' : 'upload';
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
    $mode = ($_POST['image_mode'] ?? '') === 'link' ? 'link' : 'upload';
    [$links, $linkErrors] = parse_link_rows($_POST['links'] ?? []);
    array_push($errors, ...$linkErrors);
    [$subjects, $subjectErrors] = parse_subject_rows($_POST['subjects'] ?? [], $subjectOptions);
    array_push($errors, ...$subjectErrors);

    // A link replaces any uploaded image (and the other way round).
    $img = ['image' => null, 'thumb' => null, 'thumb_source' => null, 'thumb_crop' => null];
    $a['image_url'] = null;
    if ($mode === 'link') {
        $typed = trim((string) ($_POST['image_url'] ?? ''));
        if ($typed !== '') {
            [$a['image_url'], $urlError] = parse_image_url($typed);
            if ($urlError) $errors[] = $urlError;
        }
    } elseif (!$errors) {
        [$img, $imageErrors] = process_image_fields($saved);
        array_push($errors, ...$imageErrors);
    }

    if (!$errors && !$img['image'] && !$a['image_url'] && !$a['literature']) {
        $errors[] = 'Add an image (upload or link), some literature, or both.';
    }

    if (!$errors) {
        $values = [$a['title'], $img['image'], $img['thumb'], $img['thumb_source'], $img['thumb_crop'], $a['image_url'], $a['literature']];
        if ($editing) {
            db()->prepare('UPDATE artworks SET title = ?, image = ?, thumb = ?, thumb_source = ?, thumb_crop = ?, image_url = ?, literature = ?,
                updated_at = CURRENT_TIMESTAMP WHERE id = ? AND user_id = ?')->execute([...$values, $a['id'], $user['id']]);
            $id = $a['id'];
        } else {
            db()->prepare('INSERT INTO artworks (title, image, thumb, thumb_source, thumb_crop, image_url, literature, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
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
	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>
	<form method="post" enctype="multipart/form-data" class="form-card" data-gallery-form>
		<?= csrf_field() ?>
		<div class="row g-4">
			<div class="col-lg-7">
				<label class="caps form-label" for="title">Title *</label>
				<input class="form-control mb-4" id="title" name="title" value="<?= e($a['title']) ?>" maxlength="150" required />

				<label class="caps form-label" for="literature">Literature</label>
				<p class="form-text mt-0">Optional, with no length limit. A piece needs an image, literature, or both.</p>
				<div class="rich-editor" data-rich-editor>
					<div class="rich-toolbar" role="toolbar" aria-label="Formatting" hidden>
						<button type="button" data-cmd="formatBlock" data-value="p" title="Paragraph">¶</button>
						<button type="button" data-cmd="formatBlock" data-value="h2" title="Heading">H2</button>
						<button type="button" data-cmd="formatBlock" data-value="h3" title="Subheading">H3</button>
						<span class="sep"></span>
						<button type="button" data-cmd="bold" title="Bold (Ctrl+B)"><b>B</b></button>
						<button type="button" data-cmd="italic" title="Italic (Ctrl+I)"><i>I</i></button>
						<button type="button" data-cmd="underline" title="Underline (Ctrl+U)"><u>U</u></button>
						<button type="button" data-cmd="strikeThrough" title="Strikethrough"><s>S</s></button>
						<span class="sep"></span>
						<button type="button" data-cmd="insertUnorderedList" title="Bulleted list">• List</button>
						<button type="button" data-cmd="insertOrderedList" title="Numbered list">1. List</button>
						<button type="button" data-cmd="formatBlock" data-value="blockquote" title="Quote">“ ”</button>
						<button type="button" data-cmd="insertHorizontalRule" title="Divider">—</button>
						<span class="sep"></span>
						<button type="button" data-cmd="createLink" title="Link">Link</button>
						<button type="button" data-cmd="unlink" title="Remove link">Unlink</button>
						<button type="button" data-cmd="removeFormat" title="Clear formatting">Clear</button>
						<span class="sep"></span>
						<button type="button" data-cmd="undo" title="Undo (Ctrl+Z)">↶</button>
						<button type="button" data-cmd="redo" title="Redo (Ctrl+Y)">↷</button>
					</div>
					<div class="rich-area literature" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="literature-label" hidden></div>
					<textarea class="form-control" id="literature" name="literature" rows="14"><?= e($a['literature'] ?? '') ?></textarea>
				</div>
				<span id="literature-label" hidden>Literature</span>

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
				<div class="caps form-label">Image</div>
				<div class="image-mode mb-3" role="radiogroup" aria-label="Image source">
					<label><input type="radio" name="image_mode" value="upload" <?= $mode === 'upload' ? 'checked' : '' ?> /> Upload a file</label>
					<label><input type="radio" name="image_mode" value="link" <?= $mode === 'link' ? 'checked' : '' ?> /> Link to an image</label>
				</div>
				<div data-mode-panel="upload" <?= $mode === 'upload' ? '' : 'hidden' ?>>
					<?php require __DIR__ . '/../_image_fields.php'; ?>
				</div>
				<div data-mode-panel="link" <?= $mode === 'link' ? '' : 'hidden' ?>>
					<label class="caps form-label" for="image_url">Image link</label>
					<input class="form-control" id="image_url" name="image_url" value="<?= e($a['image_url'] ?? '') ?>" maxlength="<?= IMAGE_URL_MAX ?>" placeholder="https://…/picture.png" inputmode="url" />
					<div class="form-text">A direct link to the picture file. It's shown from that site, so if it's taken down there it disappears here too. Leave empty for literature only.</div>
					<div class="link-preview mt-3" hidden><img alt="Preview of the linked image" referrerpolicy="no-referrer" /></div>
					<?php if ($saved['image']): ?><div class="form-text mt-2">Saving with a link removes the uploaded image.</div><?php endif ?>
				</div>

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
		<div class="d-flex gap-3 mt-4">
			<button class="btn-site" type="submit"><?= $editing ? 'Save changes' : 'Add to gallery' ?></button>
			<a class="btn-site btn-ghost" href="<?= $editing ? '/gallery/' . $a['id'] : '/gallery' ?>">Cancel</a>
		</div>
	</form>
</section>
<script src="/static/js/rich-editor.js" defer></script>
<script src="/static/js/horse-form.js" defer></script>
