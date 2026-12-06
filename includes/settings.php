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
 * Returns ['url', 'image', 'external', 'name', 'caption', 'horse'] or null when there's nothing to show.
 * name: the horse's name (for a piece, its first featured horse, else its first character).
 * caption: the horse's show name, or the piece's title.
 * horse: ['id', 'horse_id', 'sex'] of that horse (for the round stamp), or null for a piece with no horses.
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
            $horse = null;
            if ($firstHorse = $featured['horses'][0] ?? null) {
                $stmt = db()->prepare('SELECT id, horse_id, sex FROM characters WHERE id = ?');
                $stmt->execute([$firstHorse['id']]);
                $horse = $stmt->fetch() ?: null;
            }
            return [
                'url' => '/gallery/' . $a['id'],
                'image' => artwork_card_image($a),
                'external' => !$a['thumb'] && !$a['image'] && $a['image_url'],
                'name' => $first['name'] ?? null,
                'caption' => $a['title'],
                'horse' => $horse,
            ];
        }
        $type = 'random'; // the chosen piece was deleted
    }

    $sql = 'SELECT id, name, show_name, image, thumb, image_url, horse_id, sex FROM characters';
    if ($type === 'horses') {
        $stmt = db()->prepare("$sql WHERE id = ?");
        $stmt->execute([$id]);
        $h = $stmt->fetch();
    }
    $h = ($h ?? null) ?: db()->query("$sql WHERE COALESCE(thumb, image, image_url) IS NOT NULL ORDER BY RANDOM() LIMIT 1")->fetch();
    if (!$h) return null;
    return [
        'url' => '/horses/' . $h['id'],
        'image' => character_thumb_url($h),
        'external' => !$h['thumb'] && !$h['image'] && $h['image_url'],
        'name' => $h['name'],
        'caption' => $h['show_name'],
        'horse' => ['id' => $h['id'], 'horse_id' => $h['horse_id'], 'sex' => $h['sex']],
    ];
}

// ---------- Page background (the backdrop around the paper frame) ----------
// bg_type: default (the theme's forest backdrop) | color | gradient | image.

const BG_DIRECTIONS = ['to bottom' => 'Top to bottom', 'to right' => 'Left to right', '135deg' => 'Diagonal', 'radial' => 'From the center out'];
const BG_FITS = ['cover' => 'Fill the screen', 'contain' => 'Fit the whole image', 'tile' => 'Tile (repeat)'];

function valid_hex_color(?string $color): bool
{
    return (bool) preg_match('/^#[0-9a-f]{6}$/i', (string) $color);
}

/** A URL made safe to put inside CSS url("…") in a <style> tag. */
function css_url(string $url): string
{
    return strtr($url, ['"' => '%22', "'" => '%27', '\\' => '%5C', '(' => '%28', ')' => '%29', '<' => '%3C', '>' => '%3E',
        ' ' => '%20', "\n" => '', "\r" => '', "\t" => '']);
}

/** CSS for the body background chosen at /admin/background, or null for the theme's default. */
function site_background_css(): ?string
{
    $type = setting('bg_type', 'default');
    $color = valid_hex_color(setting('bg_color')) ? setting('bg_color') : '#2B2F1E';
    if ($type === 'color') {
        return "background: $color";
    }
    if ($type === 'gradient') {
        $color2 = valid_hex_color(setting('bg_color2')) ? setting('bg_color2') : '#424F34';
        $direction = setting('bg_direction', 'to bottom');
        $gradient = $direction === 'radial'
            ? "radial-gradient(circle at center, $color, $color2)"
            : 'linear-gradient(' . (isset(BG_DIRECTIONS[$direction]) ? $direction : 'to bottom') . ", $color, $color2)";
        return "background: $gradient fixed; background-color: $color";
    }
    if ($type === 'image') {
        $image = setting('bg_image');
        $src = $image ? character_image_url($image) : setting('bg_image_url');
        if (!$src) return null;
        $fit = setting('bg_fit', 'cover');
        $layout = match ($fit) {
            'contain' => 'center / contain no-repeat',
            'tile' => 'top left / auto repeat',
            default => 'center / cover no-repeat',
        };
        $attach = setting('bg_fixed') ? ' fixed' : '';
        return "background: url(\"" . css_url($src) . "\") $layout$attach; background-color: $color";
    }
    return null;
}
