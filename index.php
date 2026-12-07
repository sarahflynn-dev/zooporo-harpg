<?php
// Front controller: maps URLs to page files and wraps them in the shared layout.
// Works with Apache (see .htaccess) and with PHP's built-in server:
//   php -S localhost:8000 index.php

// This site targets PHP 8.4.
if (PHP_VERSION_ID < 80400) {
    http_response_code(500);
    echo 'This site requires PHP 8.4 or newer (running ' . PHP_VERSION . ').';
    return;
}

$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';

// Built-in server: serve CSS and uploaded images directly. Nothing else on disk
// (the database, includes, page files) is reachable by URL.
if (PHP_SAPI === 'cli-server' && preg_match('#^/(static|uploads)/#', $path)) {
    $file = realpath(__DIR__ . $path);
    if ($file && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && !preg_match('/\.(php\d?|phtml|phar|htaccess)$/i', $file)) {
        return false;
    }
    http_response_code(404);
    return;
}

require __DIR__ . '/includes/breeds.php';
require __DIR__ . '/includes/helpers.php';
require __DIR__ . '/includes/db.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/uploads.php';
require __DIR__ . '/includes/remote_images.php';
require __DIR__ . '/includes/accounts.php';
require __DIR__ . '/includes/discord.php';
require __DIR__ . '/includes/invites.php';
require __DIR__ . '/includes/links.php';
require __DIR__ . '/includes/pedigree.php';
require __DIR__ . '/includes/prestige.php';
require __DIR__ . '/includes/image_fields.php';
require __DIR__ . '/includes/profiles.php';
require __DIR__ . '/includes/horse_fields.php';
require __DIR__ . '/includes/profile_images.php';
require __DIR__ . '/includes/audit.php';
require __DIR__ . '/includes/gallery.php';
require __DIR__ . '/includes/settings.php';

// The old Staff page is now Handlers.
if ($path === '/staff') {
    header('Location: /handlers', true, 301);
    return;
}
if (is_file(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php'; // local secrets, see config.example.php
}

// Pattern => page file in pages/. Captured groups are passed to the page as $params.
$routes = [
    '#^/$#' => 'home',
    // Stables, handlers and pets share pages/profiles/* (see includes/profiles.php).
    '#^/(stables|handlers|pets)$#' => 'profiles/index',
    '#^/(stables|handlers|pets)/new$#' => 'profiles/form',
    '#^/(stables|handlers|pets)/(\d+)$#' => 'profiles/show',
    '#^/(stables|handlers|pets)/(\d+)/edit$#' => 'profiles/form',
    '#^/(stables|handlers|pets)/(\d+)/delete$#' => 'profiles/delete',
    '#^/breeds?/([a-z0-9-]+)$#' => 'breed', // /breed/... is the old Flask URL; unknown breeds 404 there
    '#^/(about|privacy)$#' => 'info',
    '#^/login$#' => 'login',
    '#^/logout$#' => 'logout',
    '#^/register$#' => 'register',
    '#^/admin/users$#' => 'admin/users',
    '#^/admin/invites$#' => 'admin/invites',
    '#^/admin/log$#' => 'admin/log',
    '#^/admin/banner$#' => 'admin/banner',
    '#^/admin/featured$#' => 'admin/featured',
    '#^/admin/background$#' => 'admin/background',
    '#^/admin/breeds$#' => 'admin/breeds',
    '#^/admin/menus$#' => 'admin/menus',
    '#^/account$#' => 'account/index',
    '#^/account/discord(?:/(callback|disconnect))?$#' => 'account/discord',
    '#^/gallery$#' => 'gallery/index',
    '#^/gallery/new$#' => 'gallery/form',
    '#^/gallery/(\d+)$#' => 'gallery/show',
    '#^/gallery/(\d+)/edit$#' => 'gallery/form',
    '#^/gallery/(\d+)/delete$#' => 'gallery/delete',
    '#^/horses$#' => 'characters/index',
    '#^/horses/new$#' => 'characters/form',
    '#^/horses/mass-edit$#' => 'characters/mass_edit', // admins: every horse's fields in one table
    '#^/horses/mass-upload$#' => 'characters/mass_upload', // admins: several new horses at once
    '#^/horses/(\d+)$#' => 'characters/show',
    '#^/horses/(\d+)/edit$#' => 'characters/form',
    '#^/horses/(\d+)/delete$#' => 'characters/delete',
];

$page = null;
$params = [];
foreach ($routes as $pattern => $file) {
    if (preg_match($pattern, $path, $m)) {
        $page = $file;
        $params = array_slice($m, 1);
        break;
    }
}

start_session();

// Render the page first so it can redirect or 404 before any layout is sent.
$pageTitle = null;
ob_start();
try {
    if ($page === null) {
        not_found();
    }
    require __DIR__ . "/pages/$page.php";
} catch (NotFound) {
    ob_clean();
    $pageTitle = 'Not found';
    echo '<section class="page-section"><h1 class="display page-title">Not found</h1><p>That page doesn\'t exist.</p><a class="link-arrow caps" href="/">Back home</a></section>';
}
$content = ob_get_clean();

require __DIR__ . '/includes/header.php';
echo $content;
require __DIR__ . '/includes/footer.php';
