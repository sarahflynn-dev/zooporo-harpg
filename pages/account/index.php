<?php
$user = require_login();
$stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
$stmt->execute([$user['id']]);
$u = $stmt->fetch();

$errors = [];
$form = $_POST['form'] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if ($form === 'profile') {
        $email = trim((string) ($_POST['email'] ?? ''));
        $birthday = trim((string) ($_POST['birthday'] ?? ''));
        $errors['email'] = email_error($email, $u['id']);
        $errors['birthday'] = birthday_error($birthday);
        $errors = array_filter($errors);
        $u['email'] = $email;
        $u['birthday'] = $birthday;
        if (!$errors) {
            db()->prepare('UPDATE users SET email = ?, birthday = ? WHERE id = ?')->execute([$email, $birthday, $u['id']]);
            flash('Your details were saved.');
            redirect('/account');
        }
    }

    if ($form === 'toyhouse') {
        [$toyhouse, $error] = parse_toyhouse((string) ($_POST['toyhouse'] ?? ''));
        if ($error) {
            $errors['toyhouse'] = $error;
            $u['toyhouse_username'] = (string) $_POST['toyhouse'];
        } else {
            db()->prepare('UPDATE users SET toyhouse_username = ? WHERE id = ?')->execute([$toyhouse, $u['id']]);
            flash($toyhouse ? 'Toyhouse account saved.' : 'Toyhouse account removed.');
            redirect('/account');
        }
    }

    if ($form === 'password') {
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $u['password_hash'])) {
            $errors['current_password'] = 'That isn\'t your current password.';
        } elseif ($error = password_error((string) ($_POST['new_password'] ?? ''), (string) ($_POST['new_password_confirm'] ?? ''))) {
            $errors['new_password'] = $error;
        } else {
            $hash = password_hash((string) $_POST['new_password'], PASSWORD_DEFAULT);
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$hash, $u['id']]);
            session_regenerate_id(true);
            set_login_session($u['id'], $hash); // keep this session; others are logged out
            flash('Your password was changed.');
            redirect('/account');
        }
    }
}

$invalid = fn(string $name): string => isset($errors[$name]) ? ' is-invalid' : '';
$feedback = fn(string $name): string => isset($errors[$name]) ? '<div class="invalid-feedback">' . e($errors[$name]) . '</div>' : '';
$pageTitle = 'Your account';
?>
<section class="page-section">
	<h1 class="display page-title mb-1">Your account</h1>
	<p class="caps mb-4"><?= e($u['username']) ?><?= $u['is_admin'] ? ' • admin' : '' ?> • member since <?= e(date('F Y', strtotime($u['created_at']))) ?></p>
	<?php if ($u['approved_at'] === null): ?>
		<div class="notice mb-5">Your account isn't approved right now, so you can't add or edit horses. Contact an admin if you think this is a mistake.</div>
	<?php endif ?>

	<div class="row g-5">
		<div class="col-lg-6">
			<h2 class="caps mb-3">Connections</h2>

			<div class="connection">
				<div>
					<div class="connection-name">Discord</div>
					<?php if ($u['discord_id']): ?>
						<div class="connection-detail">Connected as <strong><?= e($u['discord_username']) ?></strong></div>
					<?php elseif (discord_enabled()): ?>
						<div class="connection-detail">Not connected</div>
					<?php else: ?>
						<div class="connection-detail">Not available yet: the site owner hasn't set up Discord.</div>
					<?php endif ?>
				</div>
				<?php if ($u['discord_id']): ?>
					<form method="post" action="/account/discord/disconnect"><?= csrf_field() ?><button class="btn-site btn-ghost" type="submit">Disconnect</button></form>
				<?php elseif (discord_enabled()): ?>
					<form method="post" action="/account/discord"><?= csrf_field() ?><button class="btn-site" type="submit">Connect</button></form>
				<?php endif ?>
			</div>

			<form method="post" action="/account" class="connection form-card">
				<?= csrf_field() ?>
				<input type="hidden" name="form" value="toyhouse" />
				<div class="flex-grow-1">
					<label class="connection-name d-block mb-1" for="toyhouse">Toyhouse</label>
					<?php if ($u['toyhouse_username'] && !isset($errors['toyhouse'])): ?>
						<div class="connection-detail mb-2"><a href="<?= e(toyhouse_url($u['toyhouse_username'])) ?>" target="_blank" rel="noopener">toyhou.se/<?= e($u['toyhouse_username']) ?></a></div>
					<?php endif ?>
					<input class="form-control<?= $invalid('toyhouse') ?>" id="toyhouse" name="toyhouse" value="<?= e($u['toyhouse_username']) ?>" maxlength="100" placeholder="Username or profile link" />
					<?= $feedback('toyhouse') ?>
					<div class="form-text">Leave empty and save to remove it.</div>
				</div>
				<button class="btn-site align-self-start" type="submit">Save</button>
			</form>
		</div>

		<div class="col-lg-6">
			<h2 class="caps mb-3">Details</h2>
			<form method="post" action="/account" class="form-card mb-5" novalidate>
				<?= csrf_field() ?>
				<input type="hidden" name="form" value="profile" />
				<label class="caps form-label" for="email">Email</label>
				<input class="form-control mb-3<?= $invalid('email') ?>" id="email" name="email" type="email" value="<?= e($u['email']) ?>" autocomplete="email" required />
				<?= $feedback('email') ?>
				<label class="caps form-label" for="birthday">Birthday</label>
				<input class="form-control mb-3<?= $invalid('birthday') ?>" id="birthday" name="birthday" type="date" value="<?= e($u['birthday']) ?>" max="<?= date('Y-m-d') ?>" required />
				<?= $feedback('birthday') ?>
				<button class="btn-site" type="submit">Save details</button>
			</form>

			<h2 class="caps mb-3">Change password</h2>
			<form method="post" action="/account" class="form-card" novalidate>
				<?= csrf_field() ?>
				<input type="hidden" name="form" value="password" />
				<input type="text" name="username" value="<?= e($u['username']) ?>" autocomplete="username" hidden />
				<label class="caps form-label" for="current_password">Current password</label>
				<input class="form-control mb-3<?= $invalid('current_password') ?>" id="current_password" name="current_password" type="password" autocomplete="current-password" required />
				<?= $feedback('current_password') ?>
				<label class="caps form-label" for="new_password">New password</label>
				<input class="form-control mb-3<?= $invalid('new_password') ?>" id="new_password" name="new_password" type="password" autocomplete="new-password" minlength="10" maxlength="72" required />
				<label class="caps form-label" for="new_password_confirm">Confirm new password</label>
				<input class="form-control mb-3<?= $invalid('new_password') ?>" id="new_password_confirm" name="new_password_confirm" type="password" autocomplete="new-password" required />
				<?= $feedback('new_password') ?>
				<button class="btn-site" type="submit">Change password</button>
			</form>
		</div>
	</div>
</section>
