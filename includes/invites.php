<?php
// Single-use invite codes. Codes look like "K7QM2-XW9TP"; they're stored without the dash and
// matched ignoring case, spaces and dashes, so people can paste them however they like.

const INVITE_ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'; // no 0/O, 1/I to avoid misreading

function create_invite(?int $createdBy, ?string $note = null, ?int $validDays = null): string
{
    for ($attempt = 0; $attempt < 5; $attempt++) {
        $code = '';
        for ($i = 0; $i < 10; $i++) {
            $code .= INVITE_ALPHABET[random_int(0, strlen(INVITE_ALPHABET) - 1)];
        }
        try {
            db()->prepare('INSERT INTO invites (code, note, created_by, expires_at) VALUES (?, ?, ?, ?)')->execute([
                $code,
                $note !== null && $note !== '' ? $note : null,
                $createdBy,
                $validDays ? gmdate('Y-m-d H:i:s', time() + $validDays * 86400) : null,
            ]);
            return $code;
        } catch (PDOException) {
            // Collision with an existing code (astronomically unlikely); try a new one.
        }
    }
    throw new RuntimeException('Could not create an invite code.');
}

function normalize_invite(string $input): string
{
    return strtoupper(preg_replace('/[\s-]+/', '', $input));
}

function format_invite(string $code): string
{
    return substr($code, 0, 5) . '-' . substr($code, 5);
}

/** Returns the invite row if the code can still be used, otherwise null. */
function find_usable_invite(string $input): ?array
{
    $code = normalize_invite($input);
    if (!preg_match('/^[' . INVITE_ALPHABET . ']{10}$/', $code)) {
        return null;
    }
    $stmt = db()->prepare("SELECT * FROM invites WHERE code = ? AND used_by IS NULL
        AND (expires_at IS NULL OR expires_at > datetime('now'))");
    $stmt->execute([$code]);
    return $stmt->fetch() ?: null;
}

function invite_link(string $code): string
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . '/register?code=' . format_invite($code);
}
