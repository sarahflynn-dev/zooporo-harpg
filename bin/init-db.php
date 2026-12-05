<?php
// Set up the site's database on a server (e.g. DreamHost shared hosting) over SSH:
//
//   cd ~/harpg.zooporo.com
//   /usr/local/php84/bin/php bin/init-db.php
//
// It checks PHP and its extensions, creates the data/ and uploads/ folders, creates every table
// (runs all migrations in includes/db.php), and checks the folders that must not be public are
// protected. Safe to run again at any time: it only adds what's missing and never deletes data.
// Run it again after uploading a new version of the site to apply any new migrations.

if (PHP_SAPI !== 'cli') {
    exit;
}

$root = dirname(__DIR__);
$problems = 0;
$ok = fn(string $msg) => print("  ok    $msg\n");
$warn = fn(string $msg) => print("  WARN  $msg\n");
$fail = function (string $msg) use (&$problems) {
    $problems++;
    print("  FAIL  $msg\n");
};

echo "PHP\n";
if (PHP_VERSION_ID < 80400) {
    $fail('PHP ' . PHP_VERSION . ' is too old; the site needs 8.4. On DreamHost run this with /usr/local/php84/bin/php,'
        . ' and pick PHP 8.4 for the domain in the panel (Websites > Manage > PHP).');
    exit(1);
}
$ok('PHP ' . PHP_VERSION);
foreach (['pdo_sqlite' => true, 'gd' => true, 'fileinfo' => true, 'mbstring' => true, 'dom' => true, 'exif' => false] as $ext => $required) {
    if (extension_loaded($ext)) {
        $ok("extension $ext");
    } elseif ($required) {
        $fail("extension $ext is missing");
    } else {
        $warn("extension $ext is missing (photos from phones may come out rotated)");
    }
}
if ($problems) {
    exit(1);
}

echo "\nFolders\n";
foreach (['data', 'uploads', 'uploads/horses'] as $dir) {
    $path = "$root/$dir";
    if (!is_dir($path) && !mkdir($path, 0755, true)) {
        $fail("could not create $dir/");
        continue;
    }
    is_writable($path) ? $ok("$dir/ is writable") : $fail("$dir/ is not writable (chmod 755 $dir)");
}

// These keep the database and code out of reach of browsers. Some upload tools skip dotfiles.
foreach (['.htaccess' => 'routes pages and blocks the data, includes, pages and bin folders',
          'data/.htaccess' => 'blocks downloading the database',
          'uploads/.htaccess' => 'stops uploaded files running as scripts'] as $file => $why) {
    is_file("$root/$file") ? $ok("$file is there") : $fail("$file is missing; it $why. Upload it (it's a hidden file).");
}
if ($problems) {
    exit(1);
}

echo "\nDatabase\n";
require "$root/includes/db.php";
$fresh = !is_file(DB_PATH);
try {
    $before = $fresh ? 0 : (int) (new PDO('sqlite:' . DB_PATH))->query('PRAGMA user_version')->fetchColumn();
    $pdo = db(); // creates the file and runs every migration that hasn't run yet
} catch (Throwable $ex) {
    $fail('could not set up the database: ' . $ex->getMessage());
    exit(1);
}
$after = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
$ok(($fresh ? 'created ' : 'found ') . 'data/' . basename(DB_PATH));
$ok($after > $before ? "ran migrations " . ($before + 1) . "-$after" : "already up to date (migration $after)");
@chmod(DB_PATH, 0644);

$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $table) {
    $count = $pdo->query("SELECT COUNT(*) FROM \"$table\"")->fetchColumn();
    printf("        %-18s %d row%s\n", $table, $count, $count == 1 ? '' : 's');
}
$integrity = $pdo->query('PRAGMA integrity_check')->fetchColumn();
$integrity === 'ok' ? $ok('integrity check passed') : $fail("integrity check: $integrity");

echo "\nConfig\n";
is_file("$root/config.php")
    ? $ok('config.php is there')
    : $warn('no config.php: the Discord "Connect" button stays hidden until you copy config.example.php to config.php and fill it in');

$admins = (int) $pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
echo "\n";
if ($problems) {
    echo "Finished with $problems problem(s) above.\n";
    exit(1);
}
echo "Done.\n";
if (!$admins) {
    $php = PHP_BINARY;
    echo "\nThere's no admin account yet. Create yours (it asks for a password) and make it an admin:\n";
    echo "  $php bin/user.php add <username>\n";
    echo "  $php bin/user.php admin <username>\n";
}
