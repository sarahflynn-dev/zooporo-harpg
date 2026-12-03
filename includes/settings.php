<?php
// Site-wide settings (settings table), changed by admins at /admin/*.

/** All settings, read once per request. */
function settings(): array
{
    static $all = null;
    return $all ??= db()->query('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
}

function setting(string $key, ?string $default = null): ?string
{
    return settings()[$key] ?? $default;
}

/** Saves several settings at once; a null value removes the setting. */
function save_settings(array $values): void
{
    $set = db()->prepare('INSERT INTO settings (key, value) VALUES (?, ?)
        ON CONFLICT(key) DO UPDATE SET value = excluded.value, updated_at = CURRENT_TIMESTAMP');
    $unset = db()->prepare('DELETE FROM settings WHERE key = ?');
    foreach ($values as $key => $value) {
        $value === null ? $unset->execute([$key]) : $set->execute([$key, $value]);
    }
}

/**
 * The banner above the navbar, or null when there is none or it isn't shown on $path.
 * Returns ['src', 'alt', 'width', 'height'] (size is only known for uploaded images).
 */
function site_banner(string $path): ?array
{
    $image = setting('banner_image');
    $src = $image ? character_image_url($image) : setting('banner_url');
    if (!$src || (setting('banner_scope') === 'home' && $path !== '/')) {
        return null;
    }
    return [
        'src' => $src,
        'external' => !$image,
        'alt' => setting('banner_alt', ''),
        'width' => (int) setting('banner_width', '0') ?: null,
        'height' => (int) setting('banner_height', '0') ?: null,
    ];
}

/**
 * The horse or gallery piece in the home page's arch, from the "featured" setting
 * ("horses:<id>" or "gallery:<id>"; unset or "random" = a random horse with a picture).
 * Returns ['url', 'image', 'external', 'name', 'caption'] or null when there's nothing to show.
 * name: the horse's name (for a piece, its first featured horse, else its first character).
 * caption: the horse's show name, or the piece's title.
 */
function featured_hero(): ?array
{
    [$type, $id] = array_pad(explode(':', (string) setting('featured', 'random'), 2), 2, '0');
    $id = (int) $id;

    if ($type === 'gallery') {
        $stmt = db()->prepare('SELECT id, title, image, thumb, image_url FROM artworks WHERE id = ?');
        $stmt->execute([$id]);
        if ($a = $stmt->fetch()) {
            $featured = featured_subjects($a['id']);
            $first = ($featured['horses'] ?? $featured['handlers'] ?? $featured['pets'] ?? [])[0] ?? null;
            return [
                'url' => '/gallery/' . $a['id'],
                'image' => artwork_card_image($a),
                'external' => !$a['image'] && $a['image_url'],
                'name' => $first['name'] ?? null,
                'caption' => $a['title'],
            ];
        }
        $type = 'random'; // the chosen piece was deleted
    }

    $sql = 'SELECT id, name, show_name, image, thumb FROM characters';
    if ($type === 'horses') {
        $stmt = db()->prepare("$sql WHERE id = ?");
        $stmt->execute([$id]);
        $h = $stmt->fetch();
    }
    $h = ($h ?? null) ?: db()->query("$sql WHERE image IS NOT NULL ORDER BY RANDOM() LIMIT 1")->fetch();
    if (!$h) return null;
    return [
        'url' => '/horses/' . $h['id'],
        'image' => character_thumb_url($h),
        'external' => false,
        'name' => $h['name'],
        'caption' => $h['show_name'],
    ];
}
