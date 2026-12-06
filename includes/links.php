<?php
// External links (title + URL) on a horse, handler, pet or gallery piece, shown under its image.
// $owner picks the table (LINK_TABLES).

const LINK_TABLES = ['horse' => ['character_links', 'character_id'], 'handler' => ['handler_links', 'handler_id'], 'pet' => ['pet_links', 'pet_id'], 'stable' => ['stable_links', 'stable_id'], 'artwork' => ['artwork_links', 'artwork_id']];

const LINKS_MAX = 25;

/** Reads links[n][title|url] from the form. Returns [cleaned links, error messages]. */
function parse_link_rows(mixed $rows): array
{
    $links = [];
    $errors = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        $title = trim((string) ($row['title'] ?? ''));
        $url = trim((string) ($row['url'] ?? ''));
        if ($title === '' && $url === '') {
            continue; // blank row
        }
        if ($url === '') {
            $errors[] = "Add a web address for the link \"$title\".";
            $links[] = ['title' => $title, 'url' => $url];
            continue;
        }
        $typed = $url;
        if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
            $url = 'https://' . $url; // "toyhou.se/123" -> "https://toyhou.se/123"
        }
        $parts = parse_url($url);
        if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])
            || !filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 500) {
            $errors[] = "\"$typed\" isn't a valid web address.";
        }
        if (mb_strlen($title) > 80) {
            $errors[] = 'Link titles can be at most 80 characters.';
        }
        // No title: show the site's name instead.
        $links[] = ['title' => $title !== '' ? $title : preg_replace('/^www\./i', '', (string) ($parts['host'] ?? $url)), 'url' => $url];
    }
    if (count($links) > LINKS_MAX) {
        $errors[] = 'You can add at most ' . LINKS_MAX . ' links.';
    }
    return [$links, array_values(array_unique($errors))];
}

function load_links(int $ownerId, string $owner = 'horse'): array
{
    [$table, $column] = LINK_TABLES[$owner];
    $stmt = db()->prepare("SELECT title, url FROM $table WHERE $column = ? ORDER BY position");
    $stmt->execute([$ownerId]);
    return $stmt->fetchAll();
}

function save_links(int $ownerId, array $links, string $owner = 'horse'): void
{
    [$table, $column] = LINK_TABLES[$owner];
    db()->prepare("DELETE FROM $table WHERE $column = ?")->execute([$ownerId]);
    $insert = db()->prepare("INSERT INTO $table ($column, position, title, url) VALUES (?, ?, ?, ?)");
    foreach (array_values($links) as $i => $link) {
        $insert->execute([$ownerId, $i, $link['title'], $link['url']]);
    }
}
