<?php
// Admin-only: list accounts; revoke or restore an account's ability to add horses.
// (New accounts come in through invite codes and start out approved.)
$admin = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int) ($_POST['user_id'] ?? 0);
    $stmt = db()->prepare('SELECT id, username, approved_at, is_admin FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $target = $stmt->fetch() ?: not_found();

    switch ($_POST['action'] ?? '') {
        case 'approve':
            db()->prepare('UPDATE users SET approved_at = CURRENT_TIMESTAMP WHERE id = ? AND approved_at IS NULL')->execute([$id]);
            flash($target['username'] . ' was approved.');
            break;

        case 'decline':
            // Only unapproved accounts with no horses can be deleted here (bin/user.php delete does the rest).
            $horses = db()->prepare('SELECT COUNT(*) FROM characters WHERE user_id = ?');
            $horses->execute([$id]);
            if ($target['approved_at'] === null && !$horses->fetchColumn()) {
                db()->prepare('DELETE FROM users WHERE id = ? AND approved_at IS NULL')->execute([$id]);
                flash($target['username'] . '\'s account was deleted.');
            }
            break;

        case 'revoke':
            // Takes away adding/editing horses; their horses stay up. Admins can't be revoked here.
            if (!$target['is_admin']) {
                db()->prepare('UPDATE users SET approved_at = NULL WHERE id = ?')->execute([$id]);
                flash($target['username'] . ' can no longer add or edit horses.');
            }
            break;
    }
    redirect('/admin/users');
}

$pending = db()->query('SELECT u.id, u.username, u.email, u.birthday, u.toyhouse_username, u.discord_username, u.created_at, COUNT(c.id) AS horses
    FROM users u LEFT JOIN characters c ON c.user_id = u.id
    WHERE u.approved_at IS NULL GROUP BY u.id ORDER BY u.created_at')->fetchAll();
$approved = db()->query('SELECT u.id, u.username, u.email, u.is_admin, u.approved_at, COUNT(c.id) AS horses
    FROM users u LEFT JOIN characters c ON c.user_id = u.id
    WHERE u.approved_at IS NOT NULL GROUP BY u.id ORDER BY u.username COLLATE NOCASE')->fetchAll();

$age = fn(?string $birthday): string => $birthday ? (string) (new DateTimeImmutable($birthday))->diff(new DateTimeImmutable('today'))->y : '—';
$button = fn(int $id, string $action, string $label, string $class = '', string $confirm = ''): string =>
    '<form method="post" class="d-inline"' . ($confirm ? ' onsubmit="return confirm(\'' . e($confirm) . '\')"' : '') . '>' . csrf_field()
    . '<input type="hidden" name="user_id" value="' . $id . '" /><input type="hidden" name="action" value="' . $action . '" />'
    . '<button class="btn-site btn-sm ' . $class . '" type="submit">' . $label . '</button></form>';
$pageTitle = 'Accounts';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<?php if ($pending): ?>
		<h2 class="caps mb-3">Not approved (<?= count($pending) ?>)</h2>
		<div class="table-responsive mb-5">
			<table class="table admin-table align-middle">
				<thead><tr><th>Username</th><th>Email</th><th>Age</th><th>Toyhouse</th><th>Discord</th><th>Registered</th><th></th></tr></thead>
				<tbody>
					<?php foreach ($pending as $p): ?>
						<tr>
							<td><?= e($p['username']) ?></td>
							<td><?= e($p['email'] ?? '—') ?></td>
							<td><?= $age($p['birthday']) ?></td>
							<td><?= $p['toyhouse_username'] ? '<a href="' . e(toyhouse_url($p['toyhouse_username'])) . '" target="_blank" rel="noopener">' . e($p['toyhouse_username']) . '</a>' : '—' ?></td>
							<td><?= e($p['discord_username'] ?? '—') ?></td>
							<td><?= e(date('M j, Y', strtotime($p['created_at']))) ?></td>
							<td class="text-end text-nowrap">
								<?= $button($p['id'], 'approve', 'Approve') ?>
								<?= $p['horses'] ? '' : $button($p['id'], 'decline', 'Delete', 'btn-danger-site', 'Delete ' . $p['username'] . '\x27s account?') ?>
							</td>
						</tr>
					<?php endforeach ?>
				</tbody>
			</table>
		</div>
	<?php endif ?>

	<h2 class="caps mb-3">Approved (<?= count($approved) ?>)</h2>
	<div class="table-responsive">
		<table class="table admin-table align-middle">
			<thead><tr><th>Username</th><th>Email</th><th>Horses</th><th>Approved</th><th></th></tr></thead>
			<tbody>
				<?php foreach ($approved as $a): ?>
					<tr>
						<td><?= e($a['username']) ?><?= $a['is_admin'] ? ' <span class="caps badge-admin">Admin</span>' : '' ?></td>
						<td><?= e($a['email'] ?? '—') ?></td>
						<td><?= (int) $a['horses'] ?></td>
						<td><?= e(date('M j, Y', strtotime($a['approved_at']))) ?></td>
						<td class="text-end"><?= $a['is_admin'] ? '' : $button($a['id'], 'revoke', 'Revoke', 'btn-ghost', 'Revoke approval for ' . $a['username'] . '? Their horses stay up, but they can\'t add or edit any.') ?></td>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
</section>
