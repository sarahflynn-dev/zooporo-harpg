<?php

function start_session(): void
{
    session_name('zharpg');
    session_start([
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'use_strict_mode' => true,
    ]);
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (isset($_SESSION['user_id'], $_SESSION['auth'])) {
            $stmt = db()->prepare('SELECT id, username, password_hash, approved_at, is_admin FROM users WHERE id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $row = $stmt->fetch();
            // The session only counts while the account still has the password it logged in with,
            // so changing a password logs out every other session.
            if ($row && hash_equals(session_auth_token($row['password_hash']), $_SESSION['auth'])) {
                $user = [
                    'id' => $row['id'],
                    'username' => $row['username'],
                    'approved' => $row['approved_at'] !== null,
                    'is_admin' => (bool) $row['is_admin'],
                ];
            }
        }
    }
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        flash('Please log in first.');
        redirect('/login?next=' . urlencode($_SERVER['REQUEST_URI']));
    }
    return $user;
}

// Logged in and approved by an admin: allowed to add and edit horses.
function require_approved(): array
{
    $user = require_login();
    if (!$user['approved']) {
        flash('Your account isn\x27t approved right now, so you can\x27t add or edit horses.');
        redirect('/account');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if (!$user['is_admin']) {
        not_found();
    }
    return $user;
}

function can_add_horses(): bool
{
    return (bool) (current_user()['approved'] ?? false);
}

// $username may also be the account email.
function attempt_login(string $username, string $password): bool
{
    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE username = ? OR email = ? COLLATE NOCASE');
    $stmt->execute([$username, $username]);
    $row = $stmt->fetch();

    // Verify against a dummy hash when the user doesn't exist, so timing doesn't reveal valid usernames.
    $hash = $row['password_hash'] ?? password_hash('not-a-real-account', PASSWORD_DEFAULT);
    if (!password_verify($password, $hash) || !$row) {
        return false;
    }

    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $row['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([$row['password_hash'], $row['id']]);
    }

    session_regenerate_id(true);
    set_login_session($row['id'], $row['password_hash']);
    return true;
}

function set_login_session(int $userId, string $passwordHash): void
{
    $_SESSION['user_id'] = $userId;
    $_SESSION['auth'] = session_auth_token($passwordHash);
}

function session_auth_token(string $passwordHash): string
{
    return hash('sha256', $passwordHash);
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
