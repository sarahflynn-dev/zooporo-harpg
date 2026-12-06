<?php
// Manage site accounts from the command line. <user> can be a username or an email address.
//
//   php bin/user.php add <username>        create an approved account (asks for a password)
//   php bin/user.php approve <user>        let an account add and edit horses
//   php bin/user.php revoke <user>         stop an account adding or editing horses (its horses stay up)
//   php bin/user.php admin <user>          make an account an admin (also approves it)
//   php bin/user.php unadmin <user>        remove admin rights
//   php bin/user.php password <user>       change an account's password
//   php bin/user.php delete <user>         delete an account and everything it uploaded
//   php bin/user.php invite [count] [note] create single-use invite codes (never expire)
//   php bin/user.php list                  list accounts

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../includes/db.php';
require __DIR__ . '/../includes/invites.php';

[$script, $command, $arg, $arg2] = $argv + [null, null, null, null];

function ask_password(): string
{
    fwrite(STDOUT, 'Password (10-72 characters): ');
    $password = rtrim((string) fgets(STDIN), "\r\n");
    if (strlen($password) < 10 || strlen($password) > 72) {
        fwrite(STDERR, "Passwords need 10-72 characters.\n");
        exit(1);
    }
    return $password;
}

/** Finds an account by username or email (ignoring case), or exits with a message. */
function find_user(?string $who): array
{
    if ($who === null || $who === '') {
        fwrite(STDERR, "Give a username or email address.\n");
        exit(1);
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE username = ? OR email = ? COLLATE NOCASE');
    $stmt->execute([$who, $who]);
    $user = $stmt->fetch();
    if (!$user) {
        fwrite(STDERR, "No account with the username or email '$who'.\n");
        exit(1);
    }
    return $user;
}

switch ($command) {
    case 'add':
        if ($arg === null || !preg_match('/^[A-Za-z0-9_.-]{3,32}$/', $arg)) {
            fwrite(STDERR, "Give a username of 3-32 letters, numbers, dots, dashes or underscores.\n");
            exit(1);
        }
        try {
            db()->prepare('INSERT INTO users (username, password_hash, approved_at) VALUES (?, ?, CURRENT_TIMESTAMP)')
                ->execute([$arg, password_hash(ask_password(), PASSWORD_DEFAULT)]);
        } catch (PDOException) {
            fwrite(STDERR, "Could not create '$arg' (does it already exist?).\n");
            exit(1);
        }
        echo "Created approved account '$arg'.\n";
        break;

    case 'approve':
        $user = find_user($arg);
        db()->prepare('UPDATE users SET approved_at = COALESCE(approved_at, CURRENT_TIMESTAMP) WHERE id = ?')->execute([$user['id']]);
        echo "Approved '{$user['username']}'.\n";
        break;

    case 'revoke':
        $user = find_user($arg);
        db()->prepare('UPDATE users SET approved_at = NULL, is_admin = 0 WHERE id = ?')->execute([$user['id']]);
        echo "Revoked approval for '{$user['username']}'" . ($user['is_admin'] ? ' and removed admin rights' : '') . ".\n";
        break;

    case 'admin':
        $user = find_user($arg);
        db()->prepare('UPDATE users SET is_admin = 1, approved_at = COALESCE(approved_at, CURRENT_TIMESTAMP) WHERE id = ?')->execute([$user['id']]);
        echo "'{$user['username']}' is now an admin (and approved).\n";
        break;

    case 'unadmin':
        $user = find_user($arg);
        db()->prepare('UPDATE users SET is_admin = 0 WHERE id = ?')->execute([$user['id']]);
        echo "'{$user['username']}' is no longer an admin.\n";
        break;

    case 'password':
        $user = find_user($arg);
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash(ask_password(), PASSWORD_DEFAULT), $user['id']]);
        echo "Password changed for '{$user['username']}'.\n";
        break;

    case 'delete':
        $user = find_user($arg);
        // Collect every image file of the account's horses, stables, handlers and pets before the rows go.
        $images = [];
        $rows = [];
        foreach (['characters', 'stables', 'handlers', 'pets', 'artworks'] as $table) {
            $columns = 'image, thumb, thumb_source' . ($table === 'characters' ? ', base_image' : '') . ($table === 'stables' ? ', banner_image' : '');
            $stmt = db()->prepare("SELECT $columns FROM $table WHERE user_id = ?");
            $stmt->execute([$user['id']]);
            foreach ($stmt->fetchAll() as $row) {
                array_push($images, ...array_values($row));
                if ($table === 'characters') $rows[] = $row;
            }
        }
        foreach (['stable_images' => ['stables', 'stable_id'], 'handler_images' => ['handlers', 'handler_id'], 'pet_images' => ['pets', 'pet_id']] as $extra => [$table, $column]) {
            $stmt = db()->prepare("SELECT x.image FROM $extra x JOIN $table o ON o.id = x.$column WHERE o.user_id = ? AND x.image IS NOT NULL");
            $stmt->execute([$user['id']]);
            array_push($images, ...$stmt->fetchAll(PDO::FETCH_COLUMN)); // "More images" files
        }
        foreach (['horses' => 'characters', 'handlers' => 'handlers', 'pets' => 'pets'] as $type => $table) {
            db()->prepare("DELETE FROM artwork_subjects WHERE subject_type = ? AND subject_id IN (SELECT id FROM $table WHERE user_id = ?)")
                ->execute([$type, $user['id']]);
        }
        db()->prepare('DELETE FROM users WHERE id = ?')->execute([$user['id']]);
        require __DIR__ . '/../includes/uploads.php';
        array_map('delete_character_image', $images);
        echo "Deleted '{$user['username']}' and " . count($rows) . " horse(s).\n";
        break;

    case 'invite':
        $count = max(1, min(50, (int) ($arg ?? 1)));
        for ($i = 0; $i < $count; $i++) {
            echo format_invite(create_invite(null, $arg2)), "\n";
        }
        echo "Each code works once. Send people to /register?code=<code>, or have them type it in.\n";
        break;

    case 'list':
        foreach (db()->query('SELECT username, email, approved_at, is_admin, created_at FROM users ORDER BY username COLLATE NOCASE') as $row) {
            $status = $row['is_admin'] ? 'admin' : ($row['approved_at'] ? 'approved' : 'NOT approved');
            echo str_pad($row['username'], 20), str_pad($row['email'] ?? '-', 32), str_pad($status, 14), "created {$row['created_at']}\n";
        }
        break;

    default:
        fwrite(STDERR, "Commands: add, approve, revoke, admin, unadmin, password, delete, invite, list. See the top of bin/user.php.\n");
        exit(1);
}
