<?php
// Front controller: maps URLs to page files and wraps them in the shared layout.
// Works with Apache (see .htaccess) and with PHP's built-in server:
//   php -S 0.0.0.0:8000 index.php

$path = rtrim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), '/') ?: '/';

// Let the built-in server serve real files (CSS, images) directly.
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

$breeds = ['loshenka', 'vasteuro', 'arph', 'fionnbarr', 'lyca', 'dc', 'sharnaei'];

$routes = [
    '/' => 'home',
    '/stables' => 'stables',
    '/staff' => 'staff',
];
foreach ($breeds as $breed) {
    $routes["/breeds/$breed"] = "breeds/$breed";
    $routes["/breed/$breed"] = "breeds/$breed"; // legacy URL used by the old Flask app
}

if (!isset($routes[$path])) {
    http_response_code(404);
    echo '<h1>Not Found</h1><p>The requested URL was not found on the server.</p>';
    return;
}

require __DIR__ . '/includes/header.php';
require __DIR__ . '/pages/' . $routes[$path] . '.php';
require __DIR__ . '/includes/footer.php';
