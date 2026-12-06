<?php
// Admin-only: the breeds horses can belong to. Add, rename, reorder (the order of the breed lists
// on the horse form and the Horses filter) and delete them. A new breed is also added to the end of
// the Breeds dropdown; arrange it at /admin/menus. A breed's slug (its URL, /breeds/<slug>) is
// fixed once made, because horses store it. A breed with horses can't be deleted. A name over
// SHORT_LABEL_MAX characters needs an abbreviation (shown on stable member tiles).
require_admin();

$errors = [];
$newName = '';
$newSlug = '';
$newAbbr = '';

$find = function (int $id): array {
    $stmt = db()->prepare('SELECT b.id, b.slug, b.name, b.abbreviation, b.position, (SELECT COUNT(*) FROM characters c WHERE c.breed = b.slug) AS horses FROM breeds b WHERE b.id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: not_found();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    switch ($_POST['action'] ?? '') {
        case 'add':
            $newName = trim((string) ($_POST['name'] ?? ''));
            $newSlug = trim((string) ($_POST['slug'] ?? ''));
            $newAbbr = trim((string) ($_POST['abbreviation'] ?? ''));
            $slug = breed_slug_from($newSlug !== '' ? $newSlug : $newName);
            if ($newName === '') $errors[] = 'Give the breed a name.';
            elseif (mb_strlen($newName) > 60) $errors[] = 'Breed names can be at most 60 characters.';
            elseif ($error = abbreviation_error('breed', $newName, $newAbbr)) $errors[] = $error;
            if ($newName !== '' && isset(breeds()[$slug])) $errors[] = "There's already a breed at /breeds/$slug. Choose a different URL.";
            if (!$errors) {
                $pdo = db();
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO breeds (slug, name, abbreviation, position) VALUES (?, ?, ?, (SELECT COALESCE(MAX(position), -1) + 1 FROM breeds))')->execute([$slug, $newName, $newAbbr ?: null]);
                $pdo->prepare("INSERT INTO nav_items (menu, position, kind, breed) VALUES ('breeds', (SELECT COALESCE(MAX(position), -1) + 1 FROM nav_items WHERE menu = 'breeds'), 'breed', ?)")->execute([$slug]);
                $pdo->commit();
                flash("$newName was added, and to the end of the Breeds menu.");
                redirect('/admin/breeds');
            }
            break;

        case 'rename':
            $breed = $find((int) ($_POST['id'] ?? 0));
            $name = trim((string) ($_POST['name'] ?? ''));
            $abbr = trim((string) ($_POST['abbreviation'] ?? ''));
            if ($name === '' || mb_strlen($name) > 60) {
                $errors[] = 'Breed names need 1 to 60 characters.';
                break;
            }
            if ($error = abbreviation_error('breed', $name, $abbr)) {
                $errors[] = "{$breed['name']}: $error";
                break;
            }
            db()->prepare('UPDATE breeds SET name = ?, abbreviation = ? WHERE id = ?')->execute([$name, $abbr ?: null, $breed['id']]);
            flash(match (true) {
                $name !== $breed['name'] => "{$breed['name']} is now $name.",
                $abbr !== (string) $breed['abbreviation'] => "$name's abbreviation was saved.",
                default => 'Nothing changed.',
            });
            redirect('/admin/breeds');

        case 'up':
        case 'down':
            // Swap places with the neighbour above or below.
            $breed = $find((int) ($_POST['id'] ?? 0));
            $ids = db()->query('SELECT id FROM breeds ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN);
            $i = array_search($breed['id'], $ids);
            $j = $_POST['action'] === 'up' ? $i - 1 : $i + 1;
            if (isset($ids[$j])) {
                [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]];
                $update = db()->prepare('UPDATE breeds SET position = ? WHERE id = ?');
                foreach ($ids as $pos => $id) $update->execute([$pos, $id]);
            }
            redirect('/admin/breeds');

        case 'delete':
            $breed = $find((int) ($_POST['id'] ?? 0));
            if ($breed['horses']) {
                $errors[] = "{$breed['name']} still has horses. Move them to another breed first.";
                break;
            }
            $pdo = db();
            $pdo->beginTransaction();
            $pdo->prepare('DELETE FROM breeds WHERE id = ?')->execute([$breed['id']]);
            $pdo->prepare("DELETE FROM nav_items WHERE kind = 'breed' AND breed = ?")->execute([$breed['slug']]);
            $pdo->prepare('DELETE FROM settings WHERE key = ?')->execute(['breed_description:' . $breed['slug']]);
            $pdo->commit();
            flash("{$breed['name']} was deleted.");
            redirect('/admin/breeds');
    }
}

$rows = db()->query('SELECT b.id, b.slug, b.name, b.abbreviation, (SELECT COUNT(*) FROM characters c WHERE c.breed = b.slug) AS horses FROM breeds b ORDER BY b.position, b.id')->fetchAll();
$hidden = fn(int $id, string $action): string => csrf_field() . '<input type="hidden" name="id" value="' . $id . '" /><input type="hidden" name="action" value="' . $action . '" />';
$pageTitle = 'Breeds';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<p class="mb-4">The breeds horses can belong to, in the order they're listed on the horse form. Each has its own page with a description you can edit there. Which breeds show in the navbar, and where the dividers go, is set under <a href="/admin/menus">Menus</a>.</p>

	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>

	<div class="form-card mb-5">
		<div class="table-responsive">
			<table class="table admin-table align-middle breed-table mb-0">
				<thead><tr><th>Order</th><th>Name</th><th>Abbreviation</th><th><span class="visually-hidden">Save</span></th><th>Page</th><th>Horses</th><th></th></tr></thead>
				<tbody>
					<?php foreach ($rows as $i => $b): ?>
						<tr>
							<td class="text-nowrap">
								<form method="post" class="d-inline"><?= $hidden($b['id'], 'up') ?><button class="btn-site btn-sm btn-ghost order-btn" type="submit" <?= $i === 0 ? 'disabled' : '' ?> aria-label="Move <?= e($b['name']) ?> up">&uarr;</button></form>
								<form method="post" class="d-inline"><?= $hidden($b['id'], 'down') ?><button class="btn-site btn-sm btn-ghost order-btn" type="submit" <?= $i === count($rows) - 1 ? 'disabled' : '' ?> aria-label="Move <?= e($b['name']) ?> down">&darr;</button></form>
							</td>
							<td>
								<form method="post" class="breed-rename" id="breed-<?= (int) $b['id'] ?>">
									<?= $hidden($b['id'], 'rename') ?>
									<input class="form-control" id="breed-<?= (int) $b['id'] ?>-name" name="name" value="<?= e($b['name']) ?>" maxlength="60" required aria-label="Name of <?= e($b['slug']) ?>" />
								</form>
							</td>
							<td>
								<?php $needsAbbr = mb_strlen($b['name']) > SHORT_LABEL_MAX && trim((string) $b['abbreviation']) === ''; ?>
								<input class="form-control breed-abbr<?= $needsAbbr ? ' is-invalid' : '' ?>" form="breed-<?= (int) $b['id'] ?>" name="abbreviation" value="<?= e($b['abbreviation'] ?? '') ?>" maxlength="<?= SHORT_LABEL_MAX ?>"
									data-abbr-of="breed-<?= (int) $b['id'] ?>-name" aria-label="Abbreviation of <?= e($b['name']) ?>"<?= $needsAbbr ? ' required title="Needed: the name is over ' . SHORT_LABEL_MAX . ' characters"' : '' ?> />
							</td>
							<td><button class="btn-site btn-sm btn-ghost" type="submit" form="breed-<?= (int) $b['id'] ?>">Save</button></td>
							<td><a href="/breeds/<?= e($b['slug']) ?>">/breeds/<?= e($b['slug']) ?></a></td>
							<td><?= $b['horses'] ? '<a href="/horses?breed=' . e($b['slug']) . '">' . (int) $b['horses'] . '</a>' : '0' ?></td>
							<td class="text-end">
								<?php if ($b['horses']): ?>
									<span class="form-text" title="Move its horses to another breed to delete it">In use</span>
								<?php else: ?>
									<form method="post" class="d-inline" onsubmit="return confirm('Delete <?= e(addslashes($b['name'])) ?>? Its description is deleted too.')"><?= $hidden($b['id'], 'delete') ?><button class="btn-site btn-sm btn-danger-site" type="submit">Delete</button></form>
								<?php endif ?>
							</td>
						</tr>
					<?php endforeach ?>
				</tbody>
			</table>
		</div>
	</div>

	<h2 class="caps mb-3">Add a breed</h2>
	<form method="post" class="form-card banner-form">
		<?= csrf_field() ?>
		<input type="hidden" name="action" value="add" />
		<div class="row g-3">
			<div class="col-md-5">
				<label class="caps form-label" for="breed-name">Name</label>
				<input class="form-control" id="breed-name" name="name" value="<?= e($newName) ?>" maxlength="60" required placeholder="e.g. Lyca Mustang" />
			</div>
			<div class="col-md-3">
				<label class="caps form-label" for="breed-abbr">Abbreviation</label>
				<input class="form-control" id="breed-abbr" name="abbreviation" value="<?= e($newAbbr) ?>" maxlength="<?= SHORT_LABEL_MAX ?>" data-abbr-of="breed-name" placeholder="Needed if over <?= SHORT_LABEL_MAX ?>" />
			</div>
			<div class="col-md-4">
				<label class="caps form-label" for="breed-slug">Page URL</label>
				<input class="form-control" id="breed-slug" name="slug" value="<?= e($newSlug) ?>" maxlength="40" placeholder="made from the name" />
			</div>
		</div>
		<p class="form-text">The page will be at /breeds/<em>url</em>: lowercase letters, numbers and dashes. It can't be changed later, so leave it empty to make it from the name.
			A name over <?= SHORT_LABEL_MAX ?> characters needs an abbreviation (at most <?= SHORT_LABEL_MAX ?>), which stable pages show in its place.</p>
		<button class="btn-site mt-2" type="submit">Add breed</button>
	</form>
</section>
