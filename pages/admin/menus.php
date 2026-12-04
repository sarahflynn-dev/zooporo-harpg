<?php
// Admin-only: the navbar's Stables and Breeds dropdowns (NAV_MENUS). Each is a list of items in
// order: a breed (shows its current name, links to its page), a link (any label and web address)
// or a divider. Rows are added, moved and removed in the browser (static/js/menus.js); saving
// replaces the whole menu. Dividers at either end or next to each other aren't shown.
require_admin();

$errors = [];
$posted = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $posted = [];
    foreach (NAV_MENUS as $menu => $menuLabel) {
        $posted[$menu] = [];
        foreach ((array) ($_POST['nav'][$menu] ?? []) as $row) {
            $kind = (string) ($row['kind'] ?? '');
            $item = ['kind' => $kind, 'label' => null, 'url' => null, 'breed' => null];
            if ($kind === 'divider') {
                // nothing else to read
            } elseif ($kind === 'breed') {
                $item['breed'] = (string) ($row['breed'] ?? '');
                if (!isset(breeds()[$item['breed']])) $errors[] = "Choose a breed for each breed row in $menuLabel.";
            } elseif ($kind === 'link') {
                $item['label'] = trim((string) ($row['label'] ?? ''));
                $typedUrl = trim((string) ($row['url'] ?? ''));
                if ($item['label'] === '' && $typedUrl === '') continue; // an empty new link row
                [$item['url'], $urlError] = clean_entry_url($typedUrl);
                if ($item['label'] === '') $errors[] = "Give every link in $menuLabel a label.";
                if (mb_strlen($item['label']) > 40) $errors[] = 'Link labels can be at most 40 characters.';
                if ($typedUrl === '') $errors[] = "Give every link in $menuLabel an address (e.g. /stables or https://…).";
                elseif ($urlError) $errors[] = $urlError;
            } else {
                continue;
            }
            $posted[$menu][] = $item;
        }
    }
    $errors = array_values(array_unique($errors));
    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        $insert = $pdo->prepare('INSERT INTO nav_items (menu, position, kind, label, url, breed) VALUES (?, ?, ?, ?, ?, ?)');
        foreach ($posted as $menu => $items) {
            $pdo->prepare('DELETE FROM nav_items WHERE menu = ?')->execute([$menu]);
            foreach ($items as $pos => $item) {
                $insert->execute([$menu, $pos, $item['kind'], $item['label'], $item['url'], $item['breed']]);
            }
        }
        $pdo->commit();
        flash('The menus were saved.');
        redirect('/admin/menus');
    }
}

$menus = [];
foreach (NAV_MENUS as $menu => $menuLabel) $menus[$menu] = $posted[$menu] ?? nav_menu_rows($menu);

/** One editor row. $n is only there to keep field names unique; menus.js renumbers before saving. */
$row = function (string $menu, int|string $n, array $item): string {
    $name = fn(string $field): string => "nav[$menu][$n][$field]";
    $kind = $item['kind'];
    $html = '<li class="menu-row menu-row-' . $kind . '"><input type="hidden" name="' . $name('kind') . '" value="' . e($kind) . '" />';
    $html .= '<span class="menu-kind caps">' . ['breed' => 'Breed', 'link' => 'Link', 'divider' => 'Divider'][$kind] . '</span>';
    if ($kind === 'breed') {
        $html .= '<select class="form-select" name="' . $name('breed') . '" aria-label="Breed">';
        foreach (breeds() as $slug => $breedName) {
            $html .= '<option value="' . e($slug) . '"' . ($slug === $item['breed'] ? ' selected' : '') . '>' . e($breedName) . '</option>';
        }
        $html .= '</select>';
    } elseif ($kind === 'link') {
        $html .= '<input class="form-control" name="' . $name('label') . '" value="' . e($item['label'] ?? '') . '" maxlength="40" placeholder="Label" aria-label="Link label" />';
        $html .= '<input class="form-control" name="' . $name('url') . '" value="' . e($item['url'] ?? '') . '" maxlength="500" placeholder="/page or https://…" inputmode="url" aria-label="Link address" />';
    } else {
        $html .= '<span class="menu-divider-line" aria-hidden="true"></span>';
    }
    $html .= '<span class="menu-tools">'
        . '<button class="btn-site btn-sm btn-ghost" type="button" data-move="-1" aria-label="Move up">&uarr;</button>'
        . '<button class="btn-site btn-sm btn-ghost" type="button" data-move="1" aria-label="Move down">&darr;</button>'
        . '<button class="btn-site btn-sm btn-ghost" type="button" data-remove aria-label="Remove">&times;</button></span></li>';
    return $html;
};
$pageTitle = 'Menus';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<p class="mb-4">The dropdowns in the navbar. Add breeds, links and dividers, put them in order with the arrows, then save. Breeds are added and renamed under <a href="/admin/breeds">Breeds</a>.</p>

	<?php if ($errors): ?>
		<div class="form-error mb-4"><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach ?></div>
	<?php endif ?>

	<form method="post" class="form-card menus-form" data-menus-form>
		<?= csrf_field() ?>
		<div class="row g-5">
			<?php foreach (NAV_MENUS as $menu => $menuLabel): ?>
				<div class="col-lg-6">
					<h2 class="caps form-label mb-3"><?= e($menuLabel) ?> dropdown</h2>
					<ol class="menu-rows" data-menu="<?= $menu ?>">
						<?php foreach ($menus[$menu] as $n => $item) echo $row($menu, $n, $item); ?>
					</ol>
					<div class="menu-add d-flex flex-wrap gap-2 mt-3">
						<button class="btn-site btn-sm btn-ghost" type="button" data-add="breed">+ Breed</button>
						<button class="btn-site btn-sm btn-ghost" type="button" data-add="link">+ Link</button>
						<button class="btn-site btn-sm btn-ghost" type="button" data-add="divider">+ Divider</button>
					</div>
					<?php // Blank rows menus.js copies when adding; outside the form's fields until then. ?>
					<?php foreach (['breed', 'link', 'divider'] as $kind): ?>
						<template data-template="<?= $kind ?>"><?= $row($menu, '__n__', ['kind' => $kind, 'breed' => array_key_first(breeds())]) ?></template>
					<?php endforeach ?>
				</div>
			<?php endforeach ?>
		</div>
		<div class="d-flex gap-3 mt-4">
			<button class="btn-site" type="submit">Save menus</button>
			<a class="btn-site btn-ghost" href="/admin/menus">Undo changes</a>
		</div>
	</form>
	<script src="<?= asset('/static/js/menus.js') ?>" defer></script>
</section>
