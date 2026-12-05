<?php
// Validation shared by the registration and account pages.
// Each function returns an error message for the user, or null when the value is fine.

const MIN_AGE = 13;

function username_error(string $username): ?string
{
    if (!preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $username)) {
        return 'Usernames are 3–32 letters, numbers, dots, dashes or underscores.';
    }
    $stmt = db()->prepare('SELECT 1 FROM users WHERE username = ?');
    $stmt->execute([$username]);
    return $stmt->fetchColumn() ? 'That username is taken.' : null;
}

function email_error(string $email, ?int $exceptUserId = null): ?string
{
    if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address.';
    }
    $stmt = db()->prepare('SELECT 1 FROM users WHERE email = ? COLLATE NOCASE AND id IS NOT ?');
    $stmt->execute([$email, $exceptUserId]);
    return $stmt->fetchColumn() ? 'An account already uses that email.' : null;
}

function password_error(string $password, string $confirm): ?string
{
    if (strlen($password) < 10) return 'Passwords need at least 10 characters.';
    if (strlen($password) > 72) return 'Passwords can be at most 72 characters.';
    if ($password !== $confirm) return 'The two passwords don\'t match.';
    return null;
}

function birthday_error(string $birthday): ?string
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $birthday);
    if (!$date || $date->format('Y-m-d') !== $birthday || $date < new DateTimeImmutable('1900-01-01')) {
        return 'Enter a valid birthday.';
    }
    $today = new DateTimeImmutable('today');
    if ($date > $today) {
        return 'Your birthday can\'t be in the future.';
    }
    if ($date->diff($today)->y < MIN_AGE) {
        return 'You must be at least ' . MIN_AGE . ' to register.';
    }
    return null;
}

/** Accepts a Toyhouse username or a toyhou.se profile link; returns [username|null, error|null]. */
function parse_toyhouse(string $input): array
{
    $input = trim($input);
    if ($input === '') {
        return [null, null];
    }
    if (preg_match('#^(?:https?://)?(?:www\.)?toyhou\.se/([^/?\#]+)#i', $input, $m)) {
        $input = $m[1];
    }
    $input = ltrim($input, '@');
    if (!preg_match('/^[A-Za-z0-9_.-]{1,40}$/', $input)) {
        return [null, 'Enter a Toyhouse username like "zooporo", or your toyhou.se profile link.'];
    }
    return [$input, null];
}

function toyhouse_url(string $username): string
{
    return 'https://toyhou.se/' . rawurlencode($username);
}
