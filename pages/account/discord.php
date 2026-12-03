<?php
// /account/discord (start), /account/discord/callback, /account/discord/disconnect
$user = require_login();
$action = $params[0] ?? 'start';

if ($action === 'disconnect') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/account');
    csrf_check();
    db()->prepare('UPDATE users SET discord_id = NULL, discord_username = NULL WHERE id = ?')->execute([$user['id']]);
    flash('Discord disconnected.');
    redirect('/account');
}

if (!discord_enabled()) {
    flash('Discord connections aren\'t set up on this site yet.');
    redirect('/account');
}

if ($action === 'start') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('/account');
    csrf_check();
    redirect(discord_authorize_url());
}

// Callback from Discord.
$state = $_SESSION['discord_state'] ?? null;
unset($_SESSION['discord_state']);
if (!$state || !hash_equals($state, (string) ($_GET['state'] ?? ''))) {
    flash('That Discord sign-in expired. Please try again.');
    redirect('/account');
}
if (isset($_GET['error']) || empty($_GET['code'])) {
    flash('Discord wasn\'t connected.');
    redirect('/account');
}

try {
    $discord = discord_fetch_user((string) $_GET['code']);
    db()->prepare('UPDATE users SET discord_id = ?, discord_username = ? WHERE id = ?')
        ->execute([$discord['id'], $discord['username'], $user['id']]);
    flash('Discord connected as ' . $discord['username'] . '.');
} catch (PDOException) {
    flash('That Discord account is already connected to another account here.');
} catch (RuntimeException $ex) {
    flash($ex->getMessage());
}
redirect('/account');
