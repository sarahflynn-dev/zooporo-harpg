<?php
if (current_user()) {
    redirect('/account');
}

// Registration is invite-only. An invite link (/register?code=...) fills in the code.
$f = ['code' => trim((string) ($_GET['code'] ?? '')), 'email' => '', 'username' => '', 'birthday' => '', 'toyhouse' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    // Bots fill in every field; people never see this one.
    if (($_POST['website'] ?? '') !== '') {
        redirect('/');
    }
    foreach ($f as $key => $_) {
        $f[$key] = trim((string) ($_POST[$key] ?? ''));
    }
    $password = (string) ($_POST['password'] ?? '');

    $invite = find_usable_invite($f['code']);
    $errors['code'] = $invite ? null : ($f['code'] === '' ? 'You need an invite code to register.' : 'That invite code isn\'t valid, has expired, or has already been used.');
    $errors['email'] = email_error($f['email']);
    $errors['username'] = username_error($f['username']);
    $errors['password'] = password_error($password, (string) ($_POST['password_confirm'] ?? ''));
    $errors['birthday'] = birthday_error($f['birthday']);
    [$toyhouse, $errors['toyhouse']] = parse_toyhouse($f['toyhouse']);
    $errors = array_filter($errors);

    if (!$errors) {
        // Create the account and use up the invite together: if either fails, neither happens.
        $db = db();
        $db->beginTransaction();
        try {
            $db->prepare('INSERT INTO users (username, email, password_hash, birthday, toyhouse_username, approved_at) VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)')
                ->execute([$f['username'], $f['email'], password_hash($password, PASSWORD_DEFAULT), $f['birthday'], $toyhouse]);
            $userId = (int) $db->lastInsertId();
            $claim = $db->prepare("UPDATE invites SET used_by = ?, used_at = CURRENT_TIMESTAMP
                WHERE id = ? AND used_by IS NULL AND (expires_at IS NULL OR expires_at > datetime('now'))");
            $claim->execute([$userId, $invite['id']]);
            if ($claim->rowCount() !== 1) {
                throw new RuntimeException('invite already used');
            }
            $db->commit();
        } catch (PDOException) {
            $db->rollBack();
            // Someone took the username or email between the check and the insert.
            $errors['username'] = 'That username or email was just taken. Try another.';
        } catch (RuntimeException) {
            $db->rollBack();
            $errors['code'] = 'That invite code was just used by someone else.';
        }
    }

    if (!$errors) {
        attempt_login($f['username'], $password);
        flash('Welcome, ' . $f['username'] . '! Your account is ready.');
        redirect('/account');
    }
}

$field = function (string $name, string $label, string $type = 'text', string $extra = '') use ($f, $errors): string {
    $error = $errors[$name] ?? null;
    return '<label class="caps form-label" for="' . $name . '">' . $label . '</label>'
        . '<input class="form-control' . ($error ? ' is-invalid' : '') . '" id="' . $name . '" name="' . $name . '" type="' . $type . '"'
        . ($type !== 'password' ? ' value="' . e($f[$name] ?? '') . '"' : '') . ' ' . $extra . ' />'
        . ($error ? '<div class="invalid-feedback">' . e($error) . '</div>' : '');
};
$pageTitle = 'Register';
?>
<section class="page-section">
	<div class="form-card mx-auto" style="max-width: 560px">
		<h1 class="display page-title mb-2">Register</h1>
		<p class="mb-4">Registration is by invite only. Already have an account? <a href="/login">Log in</a>.</p>
		<form method="post" action="/register" novalidate>
			<?= csrf_field() ?>
			<div class="hp" aria-hidden="true">
				<label for="website">Leave this empty</label>
				<input id="website" name="website" tabindex="-1" autocomplete="off" />
			</div>
			<div class="row g-3">
				<div class="col-12"><?= $field('code', 'Invite code *', 'text', 'autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="20" placeholder="XXXXX-XXXXX" required') ?></div>
				<div class="col-12"><?= $field('email', 'Email *', 'email', 'autocomplete="email" maxlength="254" required') ?></div>
				<div class="col-12">
					<?= $field('username', 'Username *', 'text', 'autocomplete="username" minlength="3" maxlength="32" pattern="[A-Za-z0-9_.\-]+" required') ?>
					<?php if (empty($errors['username'])): ?><div class="form-text">3–32 letters, numbers, dots, dashes or underscores. Shown on your horses.</div><?php endif ?>
				</div>
				<div class="col-md-6"><?= $field('password', 'Password *', 'password', 'autocomplete="new-password" minlength="10" maxlength="72" required') ?></div>
				<div class="col-md-6"><?= $field('password_confirm', 'Confirm password *', 'password', 'autocomplete="new-password" required') ?></div>
				<?php if (empty($errors['password'])): ?><div class="col-12 mt-1"><div class="form-text">At least 10 characters.</div></div><?php endif ?>
				<div class="col-md-6">
					<?= $field('birthday', 'Birthday *', 'date', 'autocomplete="bday" max="' . date('Y-m-d') . '" required') ?>
					<?php if (empty($errors['birthday'])): ?><div class="form-text">Kept private. You must be <?= MIN_AGE ?> or older.</div><?php endif ?>
				</div>
				<div class="col-md-6">
					<?= $field('toyhouse', 'Toyhouse username', 'text', 'maxlength="100" placeholder="optional"') ?>
				</div>
			</div>
			<p class="form-text mt-3 mb-4">You can connect your Discord account after registering.</p>
			<button class="btn-site" type="submit">Create account</button>
		</form>
	</div>
</section>
