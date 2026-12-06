<?php
// Stables, handlers and pets share one set of pages (pages/profiles/*), configured here.
// Each type's table has: id, user_id, name, the fields below, image columns, created_at, updated_at.
// Handlers and pets also have stable_id.
//
// Field types: text (one line), select (one of 'options'), handler (a handler on this site, picked
// from a dropdown, stored as its id and shown as a link to its page), rich (formatted text from the
// rich text editor, shown as its own section) and relationship (a status from RELATIONSHIP_STATUSES plus, for any status but Single,
// a partner: a name, linked to that handler's page when it's a handler on this site; stored in
// partner_name and partner_id). Fields are shown in this order, and only when filled in; text
// fields with 'part' => 'name' are joined into one "Name" line. 'col' is the form column width.
// A type with 'links' also has titled external links, like horses. With 'name_from_parts' the form has
// no Name field: the record's name is its name parts joined, and the first of them is required.
// A text field with 'abbr_of' => 'species' is that field's abbreviation: required when it's over
// SHORT_LABEL_MAX characters, used on stable member tiles, and not shown on the profile page.

const PET_SEXES = ['male' => 'Male', 'female' => 'Female'];

const PET_SIZES = ['teacup' => 'Teacup', 'pygmy' => 'Pygmy', 'miniature' => 'Miniature', 'small' => 'Small', 'medium' => 'Medium', 'large' => 'Large', 'livestock' => 'Livestock'];

const PROFILE_TYPES = [
    'stables' => [
        'table' => 'stables',
        'one' => 'stable',
        'title' => 'Stables',
        'new_title' => 'New Stablegrounds', // the add page's heading (others say "New Handler" etc.)
        'in_stable' => false,
        'banner' => true, // a wide picture across the top of its page (banner_image / banner_image_url)
        'links' => 'stable',
        'name_fact' => 'Title', // the name is also the first line of the info
        'fields' => [
            'facility' => ['label' => 'Facility', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Boarding & training barn', 'col' => 6],
            'specialty' => ['label' => 'Specialty', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Show jumping', 'col' => 6],
            'location' => ['label' => 'Location', 'type' => 'text', 'max' => 120, 'placeholder' => 'e.g. Lexington, Kentucky'],
            'description' => ['label' => 'Description', 'type' => 'rich', 'max' => 20000],
        ],
    ],
    'handlers' => [
        'table' => 'handlers',
        'one' => 'handler',
        'title' => 'Handlers',
        'in_stable' => true,
        'name_from_parts' => true, // no Name field: the name is the first, middle and last name joined (first required)
        'links' => 'handler', // titled external links under the image (LINK_TABLES in includes/links.php)
        'fields' => [
            'first_name' => ['label' => 'First name', 'type' => 'text', 'max' => 40, 'part' => 'name', 'col' => 4],
            'middle_name' => ['label' => 'Middle name', 'type' => 'text', 'max' => 40, 'part' => 'name', 'col' => 4],
            'last_name' => ['label' => 'Last name', 'type' => 'text', 'max' => 40, 'part' => 'name', 'col' => 4],
            'age' => ['label' => 'Age', 'type' => 'text', 'max' => 40, 'placeholder' => 'e.g. 27', 'col' => 6],
            'height' => ['label' => 'Height', 'type' => 'text', 'max' => 30, 'placeholder' => 'e.g. 5\'7"', 'col' => 6],
            'role' => ['label' => 'Role', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Trainer, Groom, Rider', 'col' => 6],
            'specialty' => ['label' => 'Specialty', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Dressage, Foaling', 'col' => 6],
            'relationship_status' => ['label' => 'Relationship status', 'type' => 'relationship'],
            'bio' => ['label' => 'Description', 'type' => 'rich', 'max' => 20000],
        ],
    ],
    'pets' => [
        'table' => 'pets',
        'one' => 'pet',
        'title' => 'Pets',
        'in_stable' => true,
        'links' => 'pet',
        'fields' => [
            'species' => ['label' => 'Species', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Barn cat', 'col' => 6],
            'species_abbr' => ['label' => 'Species abbreviation', 'type' => 'text', 'max' => SHORT_LABEL_MAX, 'abbr_of' => 'species', 'col' => 6,
                'placeholder' => 'Needed if over ' . SHORT_LABEL_MAX . ' characters'],
            'sex' => ['label' => 'Sex', 'type' => 'select', 'options' => PET_SEXES, 'col' => 6],
            'age' => ['label' => 'Age', 'type' => 'text', 'max' => 40, 'placeholder' => 'e.g. 3 years', 'col' => 6],
            'size' => ['label' => 'Size', 'type' => 'select', 'options' => PET_SIZES, 'col' => 6],
            'owner_id' => ['label' => 'Owner', 'type' => 'handler', 'col' => 6],
            'bio' => ['label' => 'Description', 'type' => 'rich', 'max' => 20000],
        ],
    ],
];

const RELATIONSHIP_STATUSES = ['single' => 'Single', 'dating' => 'Dating', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed'];

/** The table columns a type's fields are stored in (a relationship field also has its partner's). */
function profile_field_columns(array $type): array
{
    $columns = [];
    foreach ($type['fields'] as $field => $def) {
        $columns[] = $field;
        if ($def['type'] === 'relationship') array_push($columns, 'partner_name', 'partner_id');
    }
    return $columns;
}

/**
 * Reads a type's fields from the form into $p. Returns [$p, errors]. $selfId is the record being
 * edited (0 for a new one), so a handler can't be linked as its own partner.
 */
function parse_profile_fields(array $type, array $p, array $post, int $selfId): array
{
    $errors = [];
    foreach ($type['fields'] as $field => $def) {
        if ($def['type'] === 'rich') {
            $p[$field] = sanitize_literature((string) ($post[$field] ?? ''));
            if ($p[$field] && mb_strlen(html_entity_decode(strip_tags($p[$field]), ENT_QUOTES | ENT_HTML5)) > $def['max']) {
                $errors[] = "{$def['label']} can be at most " . number_format($def['max']) . ' characters.';
            }
        } elseif ($def['type'] === 'relationship') {
            $status = (string) ($post[$field] ?? '');
            $p[$field] = isset(RELATIONSHIP_STATUSES[$status]) ? $status : null;
            $partner = trim((string) ($post['partner_name'] ?? ''));
            if (!$p[$field] || $p[$field] === 'single') $partner = '';
            if (mb_strlen($partner) > 80) $errors[] = 'The partner\'s name can be at most 80 characters.';
            $match = $partner !== '' ? find_handler_by_name($partner, $selfId) : null;
            $p['partner_name'] = $match['name'] ?? $partner;
            $p['partner_id'] = $match['id'] ?? null;
        } elseif ($def['type'] === 'select') {
            $value = (string) ($post[$field] ?? '');
            $p[$field] = isset($def['options'][$value]) ? $value : null;
        } elseif ($def['type'] === 'handler') {
            $id = (int) ($post[$field] ?? 0);
            $p[$field] = $id && handler_name($id) !== null ? $id : null;
            if ($id && $p[$field] === null) $errors[] = "That {$def['label']} isn't a handler on this site any more; choose another.";
        } else {
            $p[$field] = trim((string) ($post[$field] ?? ''));
            if (mb_strlen($p[$field]) > $def['max']) $errors[] = "{$def['label']} can be at most {$def['max']} characters.";
        }
    }
    foreach ($type['fields'] as $field => $def) {
        if (isset($def['abbr_of'])) {
            $error = abbreviation_error(strtolower($type['fields'][$def['abbr_of']]['label']), $p[$def['abbr_of']], $p[$field]);
            if ($error) $errors[] = $error;
        }
    }
    return [$p, $errors];
}

/** The handlers on this site, for the partner suggestions: [id, name, stable] by name. */
function partner_options(int $exceptId): array
{
    $stmt = db()->prepare('SELECT h.id, h.name, s.name AS stable FROM handlers h LEFT JOIN stables s ON s.id = h.stable_id
        WHERE h.id != ? ORDER BY h.name COLLATE NOCASE');
    $stmt->execute([$exceptId]);
    return $stmt->fetchAll();
}

/** A handler's name, or null when there's no handler with that id. */
function handler_name(int $id): ?string
{
    $stmt = db()->prepare('SELECT name FROM handlers WHERE id = ?');
    $stmt->execute([$id]);
    $name = $stmt->fetchColumn();
    return $name === false ? null : $name;
}

/** The "Owner"-style dropdown of handlers: the user's own first, then everyone else's. */
function handler_select(string $field, string $label, mixed $selected, int $userId): string
{
    $stmt = db()->prepare('SELECT h.id, h.name, h.user_id, s.name AS stable FROM handlers h LEFT JOIN stables s ON s.id = h.stable_id ORDER BY h.name COLLATE NOCASE');
    $stmt->execute();
    $groups = ['Your handlers' => [], 'Other handlers' => []];
    foreach ($stmt->fetchAll() as $h) $groups[(int) $h['user_id'] === $userId ? 'Your handlers' : 'Other handlers'][] = $h;
    $html = '<select class="form-select" id="' . e($field) . '" name="' . e($field) . '"><option value="">—</option>';
    foreach (array_filter($groups) as $group => $handlers) {
        $html .= '<optgroup label="' . $group . '">';
        foreach ($handlers as $h) {
            $html .= '<option value="' . (int) $h['id'] . '"' . ((int) $selected === (int) $h['id'] ? ' selected' : '') . '>'
                . e($h['name'] . ($h['stable'] ? " ({$h['stable']})" : '')) . '</option>';
        }
        $html .= '</optgroup>';
    }
    $html .= '</select>';
    if (!array_filter($groups)) $html .= '<div class="form-text">No handlers yet. <a href="/handlers/new">Add one</a>, then come back.</div>';
    return $html;
}

/** The handler a typed partner name refers to (its name, ignoring case), or null when none or several match. */
function find_handler_by_name(string $name, int $exceptId): ?array
{
    $matches = array_values(array_filter(partner_options($exceptId), fn($h) => mb_strtolower($h['name']) === mb_strtolower(trim($name))));
    return count($matches) === 1 ? $matches[0] : null;
}

/**
 * A profile's facts in field order, as label => HTML: the "Name" line from the name parts, the
 * other text fields, and the relationship ("Married to <a>Ann</a>"). Blank fields are left out.
 */
function profile_facts(array $type, array $p): array
{
    $facts = [];
    $nameParts = [];
    foreach ($type['fields'] as $field => $def) {
        $value = trim((string) ($p[$field] ?? ''));
        if (($def['part'] ?? null) === 'name') {
            if ($value !== '') $nameParts[] = $value;
            if ($nameParts && !isset($facts['Name'])) $facts['Name'] = null; // keeps its place in the order
            continue;
        }
        if (isset($def['abbr_of'])) continue; // only for stable member tiles
        if ($def['type'] === 'text' && $value !== '') {
            $facts[$def['label']] = e($value);
        } elseif ($def['type'] === 'select' && isset($def['options'][$value])) {
            $facts[$def['label']] = e($def['options'][$value]);
        } elseif ($def['type'] === 'handler' && $value !== '' && ($name = handler_name((int) $value)) !== null) {
            $facts[$def['label']] = '<a href="/handlers/' . (int) $value . '">' . e($name) . '</a>';
        } elseif ($def['type'] === 'relationship' && isset(RELATIONSHIP_STATUSES[$value])) {
            $facts[$def['label']] = relationship_html($value, $p['partner_name'] ?? null, $p['partner_id'] ?? null);
        }
    }
    if ($nameParts) $facts['Name'] = e(implode(' ', $nameParts));
    return $facts;
}

/** "Single", "Dating Ann", "Married to Ann", "Divorced from Ann", "Widowed (late partner: Ann)"; Ann linked when she's a handler here. */
function relationship_html(string $status, ?string $partnerName, mixed $partnerId): string
{
    $label = RELATIONSHIP_STATUSES[$status];
    if ($status === 'single' || !$partnerName) return e($label);
    $partner = e($partnerName);
    if ($partnerId && ($current = handler_name((int) $partnerId)) !== null) {
        $partner = '<a href="/handlers/' . (int) $partnerId . '">' . e($current) . '</a>'; // its name now, if renamed
    }
    return match ($status) {
        'dating' => "Dating $partner",
        'married' => "Married to $partner",
        'divorced' => "Divorced from $partner",
        'widowed' => "Widowed (late partner: $partner)",
    };
}

/** The given user's stables, for "Stable" dropdowns: [id => name]. */
function user_stables(int $userId): array
{
    $stmt = db()->prepare('SELECT id, name FROM stables WHERE user_id = ? ORDER BY name COLLATE NOCASE');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** Reads a posted stable choice; returns [stable id or null, error or null]. Only the user's own stables count. */
function parse_stable_choice(mixed $value, array $ownStables): array
{
    if ($value === null || $value === '') {
        return [null, null];
    }
    $id = (int) $value;
    return isset($ownStables[$id]) ? [$id, null] : [null, 'Choose one of your stables.'];
}

/** Renders the "Stable" dropdown. */
function stable_select(array $ownStables, ?int $selected, string $id = 'stable_id'): string
{
    $html = '<select class="form-select" id="' . $id . '" name="stable_id"><option value="">No stable</option>';
    foreach ($ownStables as $sid => $name) {
        $html .= '<option value="' . $sid . '"' . ($sid === $selected ? ' selected' : '') . '>' . e($name) . '</option>';
    }
    $html .= '</select>';
    if (!$ownStables) {
        $html .= '<div class="form-text">You have no stables yet. <a href="/stables/new">Create one</a>, then come back.</div>';
    }
    return $html;
}

function render_card(string $url, string $name, ?string $thumbUrl, string $subtitle = '', ?string $showName = null): void
{
    require __DIR__ . '/../pages/_card.php';
}

/** A horse card: name, show name (if any), then breed • sex. Needs id, name, show_name, breed, sex, image, thumb. */
function horse_card(array $h): void
{
    $subtitle = implode(' • ', array_filter([breed_name($h['breed']), $h['sex'] ?? null]));
    render_card('/horses/' . $h['id'], $h['name'], character_thumb_url($h), $subtitle, $h['show_name'] ?? null);
}

/**
 * A stable banner's crop, as posted by the banner cropper (static/js/banner-crop.js): JSON
 * {x, y, w, h, r}. x/y/w/h are the shown part as fractions of the picture's width and height,
 * r its height / width. Fractions rather than pixels, so a linked banner needs no download.
 * Returns the cleaned JSON, or null for none (the banner is then centered).
 */
function parse_banner_crop(string $posted): ?string
{
    $c = json_decode($posted, true);
    if (!is_array($c)) return null;
    foreach (['x', 'y', 'w', 'h', 'r'] as $k) {
        if (!isset($c[$k]) || !is_numeric($c[$k])) return null;
        $c[$k] = round((float) $c[$k], 5);
    }
    if ($c['w'] <= 0 || $c['h'] <= 0 || $c['w'] > 1.001 || $c['h'] > 1.001 || $c['x'] < -0.001 || $c['y'] < -0.001
        || $c['x'] + $c['w'] > 1.001 || $c['y'] + $c['h'] > 1.001 || $c['r'] <= 0 || $c['r'] > 20) return null;
    return json_encode(['x' => $c['x'], 'y' => $c['y'], 'w' => $c['w'], 'h' => $c['h'], 'r' => $c['r']]);
}

/**
 * How to show a cropped banner: 'img' is the style that puts the cropped part exactly in a 3:1
 * box (.stable-banner.is-cropped), 'focus' an object-position for other shapes (the stables list
 * cards) that keeps the middle of the crop in view. Null when there's no crop.
 */
function banner_crop(?string $json): ?array
{
    $c = $json ? json_decode($json, true) : null;
    if (!is_array($c) || empty($c['w'])) return null;
    $pct = fn(float $v) => rtrim(rtrim(number_format($v * 100, 4, '.', ''), '0'), '.') . '%';
    // Percentages of the box's width: the picture is 1/w as wide as the box, shifted left by x/w,
    // and up by y (of its own height, r times its width) — margin-top % is of the width too.
    return [
        'img' => 'width:' . $pct(1 / $c['w']) . ';left:' . $pct(-$c['x'] / $c['w']) . ';margin-top:' . $pct(-$c['y'] * $c['r'] / $c['w']),
        'focus' => $pct(banner_focus($c['x'], $c['w'])) . ' ' . $pct(banner_focus($c['y'], $c['h'])),
    ];
}

/** object-position for one axis that centers the crop's middle (as near as the shape allows). */
function banner_focus(float $start, float $size): float
{
    return $size >= 1 ? 0.5 : max(0, min(1, $start / (1 - $size)));
}
