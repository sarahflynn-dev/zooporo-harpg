<?php
// "Connect Discord" via Discord OAuth2 (identify scope only: user id and username).
// Set DISCORD_CLIENT_ID and DISCORD_CLIENT_SECRET in config.php to turn it on.

function discord_enabled(): bool
{
    return defined('DISCORD_CLIENT_ID') && DISCORD_CLIENT_ID !== ''
        && defined('DISCORD_CLIENT_SECRET') && DISCORD_CLIENT_SECRET !== '';
}

function discord_redirect_uri(): string
{
    if (defined('DISCORD_REDIRECT_URI') && DISCORD_REDIRECT_URI !== '') {
        return DISCORD_REDIRECT_URI;
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . $_SERVER['HTTP_HOST'] . '/account/discord/callback';
}

function discord_authorize_url(): string
{
    $_SESSION['discord_state'] = bin2hex(random_bytes(16));
    return 'https://discord.com/oauth2/authorize?' . http_build_query([
        'client_id' => DISCORD_CLIENT_ID,
        'response_type' => 'code',
        'scope' => 'identify',
        'redirect_uri' => discord_redirect_uri(),
        'state' => $_SESSION['discord_state'],
        'prompt' => 'none',
    ]);
}

/** Exchanges the callback code for the Discord user; returns ['id' => ..., 'username' => ...]. */
function discord_fetch_user(string $code): array
{
    $token = discord_http('POST', 'https://discord.com/api/v10/oauth2/token', http_build_query([
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => discord_redirect_uri(),
        'client_id' => DISCORD_CLIENT_ID,
        'client_secret' => DISCORD_CLIENT_SECRET,
    ]), 'Content-Type: application/x-www-form-urlencoded');

    if (empty($token['access_token'])) {
        throw new RuntimeException('Discord did not accept the sign-in. Please try again.');
    }
    $user = discord_http('GET', 'https://discord.com/api/v10/users/@me', null, 'Authorization: Bearer ' . $token['access_token']);
    if (empty($user['id']) || empty($user['username'])) {
        throw new RuntimeException('Could not read your Discord account. Please try again.');
    }
    return ['id' => (string) $user['id'], 'username' => (string) $user['username']];
}

function discord_http(string $method, string $url, ?string $body, string $header): array
{
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => $header . "\r\nAccept: application/json\r\nUser-Agent: ZooporoHARPG (local site, 1.0)",
        'content' => $body ?? '',
        'timeout' => 10,
        'ignore_errors' => true,
    ]]);
    $response = @file_get_contents($url, false, $context);
    if ($response === false) {
        throw new RuntimeException('Could not reach Discord. Please try again.');
    }
    return json_decode($response, true) ?: [];
}
