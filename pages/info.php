<?php
// Simple text pages linked from the footer: /about and /privacy.
// Admins edit them right here ("Edit page" opens ?edit=1 with the rich text editor), like breed
// descriptions. The text is stored as the setting page:<slug>; until then INFO_PAGES' default shows.
$slug = $params[0];
$info = INFO_PAGES[$slug];
$pageTitle = $info['title'];
$settingKey = "page:$slug";
$user = current_user();
$isAdmin = $user && $user['is_admin'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    csrf_check();
    $html = sanitize_literature((string) ($_POST['body'] ?? ''));
    save_settings([$settingKey => $html]); // empty goes back to the default text
    flash("The {$info['title']} page was " . ($html ? 'saved.' : 'reset to its starter text.'));
    redirect("/$slug");
}

$editing = $isAdmin && isset($_GET['edit']);
$saved = setting($settingKey);
$body = $saved ?: $info['default'];
?>
<section class="page-section info-page">
	<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
		<h1 class="display page-title mb-0"><?= e($info['title']) ?></h1>
		<?php if ($isAdmin && !$editing): ?>
			<a class="btn-site btn-sm btn-ghost" href="/<?= $slug ?>?edit=1#page-edit">Edit page</a>
		<?php endif ?>
	</div>

	<?php if ($editing): ?>
		<div class="d-flex gap-3 mb-4 form-actions">
			<button class="btn-site" type="submit" form="page-edit">Save page</button>
			<a class="btn-site btn-ghost" href="/<?= $slug ?>">Cancel</a>
		</div>
		<form method="post" class="form-card" id="page-edit">
			<?= csrf_field() ?>
			<?php if (!$saved): ?><p class="form-text mt-0">This is the starter text. Change anything, then save.</p><?php endif ?>
			<?php $editorName = 'body'; $editorLabel = $info['title'] . ' page'; $editorValue = $body; require __DIR__ . '/_rich_editor.php'; ?>
			<p class="form-text">Save with it empty to go back to the starter text.</p>
		</form>
		<div class="d-flex gap-3 mt-4 form-actions">
			<button class="btn-site" type="submit" form="page-edit">Save page</button>
			<a class="btn-site btn-ghost" href="/<?= $slug ?>">Cancel</a>
		</div>
		<script src="<?= asset('/static/js/rich-editor.js') ?>" defer></script>
	<?php else: ?>
		<?php // Saved text is sanitized when saved (sanitize_literature); the defaults are written in code. ?>
		<div class="story-section">
			<div class="literature"><?= $body ?></div>
		</div>
	<?php endif ?>
</section>
