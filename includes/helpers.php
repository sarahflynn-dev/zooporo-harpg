<?php

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function not_found(): never
{
    http_response_code(404);
    throw new NotFound();
}

final class NotFound extends Exception {}

// ---- Flash messages (shown once on the next page) ----
function flash(string $message): void
{
    $_SESSION['flash'][] = $message;
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// ---- CSRF protection for every POST form ----
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '" />';
}

function csrf_check(): void
{
    // PHP drops the whole form when the upload is over post_max_size, so say that rather than "session expired".
    if (!$_POST && !$_FILES && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        http_response_code(413);
        exit('That was too much to upload at once (the limit is ' . ini_get('post_max_size') . 'B in total). Go back and add fewer or smaller images per save.');
    }
    if (!hash_equals(csrf_token(), (string) ($_POST['_csrf'] ?? ''))) {
        http_response_code(400);
        exit('Your session expired. Go back, reload the page and try again.');
    }
}

/** The site's logo mark (a cat mask) as inline SVG, colored by the surrounding text color. */
function site_logo_svg(): string
{
    return '<svg class="site-logo" viewBox="0 0 83.44 100" width="21" height="26" aria-hidden="true" focusable="false"><path fill="currentColor" fill-rule="evenodd" d="M0 0 4.81 39.94 3.53 51.93 3.8 68.38 4.39 71.17 5.77 75.07 7.46 78.42 9.7 81.77 11.57 84 14.78 87.12 18.12 89.68 21.19 91.57 29 95.24 41.55 100 48.79 97.47 58.28 93.52 63.57 90.77 67.2 88.27 72.31 83.44 75.4 79.26 78.16 73.68 79.53 68.66 79.84 60.85 79.84 51.93 78.56 39.94 83.44 0.07 48.52 17.43 41.27 17.03 35.41 17.54ZM7.61 39.66 9.48 39.58 12.27 40.11 14.5 41 17.29 42.69 19.24 44.27 22.12 47.19 24.09 49.7 26.07 52.77 24.82 54 23.98 54.3 23.14 54.23 21.3 53.05 17.89 49.14 17.6 49.14 18.73 54.16 18.72 55.56 18.23 56.95 17.29 57.84 15.61 58.44 13.1 58.69 10.28 58.62 13.98 62.53 14.88 64.2 15.01 65.04 14.86 66.43 14.33 67.54 13.21 68.94 11.31 70.61 11.43 70.87 16.17 70.24 18.12 70.56 19.2 71.17 20.12 72.28 20.45 73.12 20.76 74.79 20.91 78.43 24.54 74.44 25.65 73.66 27.05 73.27 27.88 73.34 29.56 74.12 31.23 75.53 33.18 77.74 33.31 77.3 32.52 74.52 32.32 72.56 32.53 70.89 33.18 69.65 33.54 70.05 35.21 76.19 36.81 84.42 25.93 82.43 21.47 81.28 17.57 79.93 13.94 78.22 11.43 76.58 9.39 74.79 7.42 72.28 6.3 70.05 5.51 67.27 4.92 62.25 4.79 56.11 5.19 47.47 6.04 40.22 6.41 39.87ZM73.26 39.66 75.56 39.62 76.96 39.87 77.33 40.22 78.18 47.47 78.58 56.11 78.4 62.8 77.61 68.38 77.07 70.05 75.95 72.28 73.98 74.79 71.94 76.58 69.43 78.22 65.8 79.93 61.9 81.28 57.72 82.37 46.56 84.42 48.16 76.19 49.82 70.05 50.19 69.65 50.84 70.89 51.05 72.56 50.85 74.52 50.06 77.3 50.19 77.74 52.04 75.63 53.81 74.12 55.49 73.34 56.32 73.27 57.72 73.66 58.83 74.44 62.46 78.43 62.61 74.79 62.91 73.12 63.25 72.28 64.17 71.17 65.25 70.56 67.2 70.24 71.94 70.87 72.06 70.61 70.16 68.94 69.04 67.54 68.51 66.43 68.36 65.04 68.49 64.2 69.39 62.53 73.09 58.62 70.26 58.69 67.76 58.44 66.08 57.84 65.13 56.95 64.65 55.56 64.64 54.16 65.76 49.14 65.48 49.14 62.07 53.05 60.23 54.23 59.39 54.3 58.55 54 57.3 52.77 61.02 47.47 64.69 43.77 66.92 42.1 68.87 41 71.1 40.11ZM24.23 61.97 25.37 61.88 26.21 62.61 26.62 63.36 26.85 64.76 26.59 65.87 25.65 66.78 24.82 66.79 24.26 66.46 23.38 65.04 23.38 63.08ZM57.88 61.97 58.83 61.84 59.39 62.14 60.09 63.64 59.78 65.59 59.11 66.46 58.28 66.83 57.72 66.78 57.16 66.37 56.78 65.87 56.52 64.76 56.86 63.08Z"/></svg>';
}

/**
 * A /static/ file's URL with its modification time added (?v=...), so browsers fetch the new
 * version as soon as it changes instead of using a cached copy (DreamHost caches these for 30 days).
 */
function asset(string $path): string
{
    $file = __DIR__ . '/..' . $path;
    return is_file($file) ? $path . '?v=' . filemtime($file) : $path;
}

/**
 * The social icons in the footer: name => [profile address, icon]. Use '#' for a profile
 * that isn't set up yet. Icons are simple line drawings
 * colored by the text color.
 */
const FOOTER_SOCIALS = [
    'Toyhouse' => ['https://toyhou.se/Zooporo', '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"><path d="M3.5 11 12 4l8.5 7"/><path d="M5.5 9.5V20h13V9.5"/><path d="M10 20v-5.5h4V20"/></svg>'],
    'Instagram' => ['https://www.instagram.com/zooporo/', '<svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1" fill="currentColor" stroke="none"/></svg>'],
    'X' => ['https://x.com/zooporoart', '<svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M4 3.5h4.6l11.4 17H15.4z"/><path d="M5 20.5 11 13.7l1.1 1.6L6.9 20.5zM13.2 9.6 18.4 3.5h1.9l-6 7z"/></svg>'],
    'Bluesky' => ['https://bsky.app/profile/zooporo.bsky.social', '<svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor"><path d="M12 10.6C10.6 7.8 6.9 2.8 4.1 3.6 2.2 4.1 2.6 7.2 3.4 9.4c.9 2.4 3.4 3.2 5.6 3-3.6.7-4.9 2.9-3 5 2.6 2.8 4.8.6 6-1.9 1.2 2.5 3.4 4.7 6 1.9 1.9-2.1.6-4.3-3-5 2.2.2 4.7-.6 5.6-3 .8-2.2 1.2-5.3-.7-5.8-2.8-.8-6.5 4.2-7.9 7z"/></svg>'],
];

/**
 * The footer's text pages (pages/info.php). 'default' is the starter text shown until an admin
 * edits the page; it's only a starting point, so read it over and make it your own.
 */
const INFO_PAGES = [
    'about' => [
        'title' => 'About',
        'default' => <<<'HTML'
<p>Hi! I'm Sayjay, a 26 year old HARPG player. This site is my archive: my breed collection, my characters and their stables, and the art and stories behind them.</p>
<h2>What's here</h2>
<ul><li><strong>Horses</strong>: every horse's profile, with its art, genetics and story.</li><li><strong>Stables, handlers and pets</strong>: the people and places around them.</li><li><strong>Gallery</strong>: art and writing, linked to the characters in each piece.</li></ul>
<p>You can also find me on Toyhouse, Instagram, X and Bluesky; the links are at the bottom of every page.</p>
HTML,
    ],
    'privacy' => [
        'title' => 'Privacy',
        'default' => <<<'HTML'
<p>This is a small personal site. Here is what it stores and why.</p>
<h2>If you just visit</h2>
<p>The site doesn't use analytics, ads or tracking cookies. Like any website, the hosting provider (DreamHost) keeps standard server logs, such as IP addresses and the pages requested. Fonts and page styles are loaded from Google Fonts and jsDelivr, and some artwork may be shown from other sites it is linked from; those services can see your IP address when your browser loads them.</p>
<h2>If you have an account</h2>
<p>Accounts are by invitation. The site stores what you give it: your username, your email address if you add one, and your password, saved only as a secure hash. If you connect Discord, it stores your Discord user ID and username, nothing else. The horses, profiles, images and writing you add are stored so they can be shown on the site.</p>
<p>Signing in sets one cookie that keeps you logged in. It isn't used for anything else.</p>
<h2>Your data</h2>
<p>Nothing is sold or shared. To have your account and everything you added deleted, contact me through one of the social links at the bottom of the page.</p>
HTML,
    ],
];

