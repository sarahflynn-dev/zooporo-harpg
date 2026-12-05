<?php
// Admin-only: create and manage single-use invite codes.
$admin = require_admin();
$newCodes = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'create') {
        $count = max(1, min(20, (int) ($_POST['count'] ?? 1)));
        $days = (int) ($_POST['days'] ?? 0);
        $note = mb_substr(trim((string) ($_POST['note'] ?? '')), 0, 100);
        for ($i = 0; $i < $count; $i++) {
            $newCodes[] = create_invite($admin['id'], $note, $days > 0 ? $days : null);
        }
        $_SESSION['new_invites'] = $newCodes;
        redirect('/admin/invites');
    }
    if (($_POST['action'] ?? '') === 'delete') {
        // Only unused codes can be deleted; used ones stay as a record of who invited whom.
        db()->prepare('DELETE FROM invites WHERE id = ? AND used_by IS NULL')->execute([(int) ($_POST['invite_id'] ?? 0)]);
        flash('Invite code deleted.');
        redirect('/admin/invites');
    }
}

$newCodes = $_SESSION['new_invites'] ?? [];
unset($_SESSION['new_invites']);

$invites = db()->query("SELECT i.*, c.username AS creator, u.username AS used_by_name,
        (i.used_by IS NULL AND i.expires_at IS NOT NULL AND i.expires_at <= datetime('now')) AS expired
    FROM invites i
    LEFT JOIN users c ON c.id = i.created_by
    LEFT JOIN users u ON u.id = i.used_by
    ORDER BY (i.used_at IS NOT NULL), i.created_at DESC, i.id DESC")->fetchAll();
$pageTitle = 'Invites';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<?php if ($newCodes): ?>
		<div class="notice mb-4">
			<div class="caps mb-2">New invite <?= count($newCodes) === 1 ? 'link' : 'links' ?> — send one to each person</div>
			<?php foreach ($newCodes as $code): ?>
				<div class="invite-new"><code><?= e(format_invite($code)) ?></code> <input class="form-control form-control-sm" value="<?= e(invite_link($code)) ?>" readonly onclick="this.select()" aria-label="Invite link" /></div>
			<?php endforeach ?>
		</div>
	<?php endif ?>

	<form method="post" class="form-card invite-create mb-5">
		<?= csrf_field() ?>
		<input type="hidden" name="action" value="create" />
		<div class="row g-3 align-items-end">
			<div class="col-6 col-md-2">
				<label class="caps form-label" for="count">How many</label>
				<input class="form-control" id="count" name="count" type="number" min="1" max="20" value="1" />
			</div>
			<div class="col-6 col-md-3">
				<label class="caps form-label" for="days">Expires</label>
				<select class="form-select" id="days" name="days">
					<option value="0">Never</option>
					<option value="1">After 1 day</option>
					<option value="7" selected>After 7 days</option>
					<option value="30">After 30 days</option>
				</select>
			</div>
			<div class="col-md-4">
				<label class="caps form-label" for="note">Note (who it's for)</label>
				<input class="form-control" id="note" name="note" maxlength="100" placeholder="optional" />
			</div>
			<div class="col-md-3"><button class="btn-site w-100" type="submit">Create invite</button></div>
		</div>
	</form>

	<h2 class="caps mb-3">Invite codes (<?= count($invites) ?>)</h2>
	<?php if (!$invites): ?>
		<p>No invite codes yet.</p>
	<?php else: ?>
		<div class="table-responsive">
			<table class="table admin-table align-middle">
				<thead><tr><th>Code</th><th>Note</th><th>Status</th><th>Created</th><th></th></tr></thead>
				<tbody>
					<?php foreach ($invites as $i): ?>
						<tr class="<?= $i['used_by'] || $i['used_at'] || $i['expired'] ? 'text-muted-row' : '' ?>">
							<td><code><?= e(format_invite($i['code'])) ?></code></td>
							<td><?= e($i['note'] ?? '—') ?></td>
							<td>
								<?php if ($i['used_at']): ?>
									Used by <?= e($i['used_by_name'] ?? 'a deleted account') ?> · <?= e(date('M j, Y', strtotime($i['used_at']))) ?>
								<?php elseif ($i['expired']): ?>
									Expired
								<?php else: ?>
									Unused<?= $i['expires_at'] ? ' · expires ' . e(date('M j, Y', strtotime($i['expires_at'] . ' UTC'))) : '' ?>
								<?php endif ?>
							</td>
							<td><?= e(date('M j, Y', strtotime($i['created_at']))) ?><?= $i['creator'] ? ' · ' . e($i['creator']) : '' ?></td>
							<td class="text-end text-nowrap">
								<?php if (!$i['used_at']): ?>
									<?php if (!$i['expired']): ?>
										<button class="btn-site btn-sm btn-ghost" type="button" onclick="navigator.clipboard.writeText(<?= e(json_encode(invite_link($i['code']))) ?>); this.textContent = 'Copied'">Copy link</button>
									<?php endif ?>
									<form method="post" class="d-inline" onsubmit="return confirm('Delete this invite code?')">
										<?= csrf_field() ?>
										<input type="hidden" name="action" value="delete" />
										<input type="hidden" name="invite_id" value="<?= $i['id'] ?>" />
										<button class="btn-site btn-sm btn-danger-site" type="submit">Delete</button>
									</form>
								<?php endif ?>
							</td>
						</tr>
					<?php endforeach ?>
				</tbody>
			</table>
		</div>
	<?php endif ?>
</section>
