<?php
$next = (string) ($_GET['next'] ?? '/horses');
// Only allow local paths, never another site.
if (!str_starts_with($next, '/') || str_starts_with($next, '//') || str_contains($next, '\\')) {
    $next = '/horses';
}

if (current_user()) {
    redirect($next);
}

$error = null;
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim((string) ($_POST['username'] ?? ''));
    if (attempt_login($username, (string) ($_POST['password'] ?? ''))) {
        flash('Welcome back, ' . $username . '.');
        redirect($next);
    }
    $error = 'That username and password don\'t match.';
}
$pageTitle = 'Log in';
?>
<section class="page-section">
	<div class="form-card mx-auto" style="max-width: 420px">
		<h1 class="display page-title mb-4">Log in</h1>
		<?php if ($error): ?><div class="form-error mb-3"><?= e($error) ?></div><?php endif ?>
		<form method="post" action="/login?next=<?= e(urlencode($next)) ?>">
			<?= csrf_field() ?>
			<label class="caps form-label" for="username">Username or email</label>
			<input class="form-control mb-3" id="username" name="username" value="<?= e($username) ?>" autocomplete="username" required autofocus />
			<label class="caps form-label" for="password">Password</label>
			<input class="form-control mb-4" id="password" name="password" type="password" autocomplete="current-password" required />
			<button class="btn-site" type="submit">Log in</button>
			<p class="mt-4 mb-0">Have an invite code? <a href="/register">Create an account</a>.</p>
		</form>
	</div>
</section>
