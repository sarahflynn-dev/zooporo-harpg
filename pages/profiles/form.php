<?php
// /stables/new, /stables/{id}/edit (and the same for handlers and pets).
$user = require_approved();
$slug = $params[0];
$type = PROFILE_TYPES[$slug];
$t = $type['table'];
$editing = isset($params[1]);

$p = ['name' => '', 'stable_id' => null, 'image' => null, 'image_url' => null, 'thumb' => null, 'thumb_source' => null, 'thumb_source_url' => null, 'thumb_crop' => null]
    + array_fill_keys(array_keys($type['fields']), '');
if ($editing) {
    $stmt = db()->prepare("SELECT * FROM $t WHERE id = ? AND user_id = ?");
    $stmt->execute([$params[1], $user['id']]);
    $p = $stmt->fetch() ?: not_found();
}
$saved = $p;
$stables = $type['in_stable'] ? user_stables($user['id']) : [];
if (!$editing && $type['in_stable'] && isset($_GET['stable'])) {
    $p['stable_id'] = parse_stable_choice($_GET['stable'], $stables)[0]; // "Add handler" from a stable page
}

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $p['name'] = trim((string) ($_POST['name'] ?? ''));
    if ($p['name'] === '') $errors[] = 'Give the ' . $type['one'] . ' a name.';
    if (mb_strlen($p['name']) > 80) $errors[] = 'Name can be at most 80 characters.';
    foreach ($type['fields'] as $field => $def) {
        $p[$field] = trim((string) ($_POST[$field] ?? ''));
        if (mb_strlen($p[$field]) > $def['max']) $errors[] = "{$def['label']} can be at most {$def['max']} characters.";
    }
    if ($type['in_stable']) {
        [$p['stable_id'], $stableError] = parse_stable_choice($_POST['stable_id'] ?? '', $stables);
        if ($stableError) $errors[] = $stableError;
    }

    $img = null;
    if (!$errors) {
        [$img, $imageErrors] = process_image_fields($saved);
        array_push($errors, ...$imageErrors);
    }

    if (!$errors) {
        // Column names come from PROFILE_TYPES (code), never from the request.
        $columns = ['name', ...array_keys($type['fields']), ...($type['in_stable'] ? ['stable_id'] : []), ...IMAGE_COLUMNS];
        $values = [];
        foreach ($columns as $col) {
            $values[] = in_array($col, IMAGE_COLUMNS, true) ? $img[$col] : (($p[$col] ?? '') === '' ? null : $p[$col]);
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
        audit($user, $editing ? 'edited' : 'added', $slug, $id, $p['name']);
        cleanup_image_files($saved, $img);
        flash($p['name'] . ($editing ? ' was updated.' : ' was added.'));
        redirect("/$slug/$id");
    }
}
$pageTitle = $editing ? 'Edit ' . $p['name'] : ($type['new_title'] ?? 'New ' . ucfirst($type['one']));
?>
<section class="page-section">
	<h1 class="display page-title mb-4"><?= e($pageTitle) ?></h1>
	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>
	<form method="post" enctype="multipart/form-data" class="form-card">
		<?= csrf_field() ?>
		<div class="row g-4">
			<div class="col-lg-7">
				<div class="row g-3">
					<div class="col-md-<?= $type['in_stable'] ? 6 : 12 ?>">
						<label class="caps form-label" for="name">Name *</label>
						<input class="form-control" id="name" name="name" value="<?= e($p['name']) ?>" maxlength="80" required />
					</div>
					<?php if ($type['in_stable']): ?>
						<div class="col-md-6">
							<label class="caps form-label" for="stable_id">Stable</label>
							<?= stable_select($stables, $p['stable_id'] !== null ? (int) $p['stable_id'] : null) ?>
						</div>
					<?php endif ?>
					<?php foreach ($type['fields'] as $field => $def): ?>
						<div class="col-12">
							<label class="caps form-label" for="<?= $field ?>"><?= e($def['label']) ?></label>
							<?php if ($def['type'] === 'textarea'): ?>
								<textarea class="form-control" id="<?= $field ?>" name="<?= $field ?>" rows="<?= $def['rows'] ?>" maxlength="<?= $def['max'] ?>"><?= e($p[$field]) ?></textarea>
							<?php else: ?>
								<input class="form-control" id="<?= $field ?>" name="<?= $field ?>" value="<?= e($p[$field]) ?>" maxlength="<?= $def['max'] ?>" placeholder="<?= e($def['placeholder'] ?? '') ?>" />
							<?php endif ?>
						</div>
					<?php endforeach ?>
				</div>
			</div>
			<div class="col-lg-5">
				<?php require __DIR__ . '/../_image_fields.php'; ?>
			</div>
		</div>
		<div class="d-flex gap-3 mt-4">
			<button class="btn-site" type="submit"><?= $editing ? 'Save changes' : 'Add ' . e($type['one']) ?></button>
			<a class="btn-site btn-ghost" href="<?= $editing ? "/$slug/{$p['id']}" : "/$slug" ?>">Cancel</a>
		</div>
	</form>
</section>
