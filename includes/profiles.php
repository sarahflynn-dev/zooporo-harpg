<?php
// Stables, handlers and pets share one set of pages (pages/profiles/*), configured here.
// Each type's table has: id, user_id, name, the fields below, image columns, created_at, updated_at.
// Handlers and pets also have stable_id.

const PROFILE_TYPES = [
    'stables' => [
        'table' => 'stables',
        'one' => 'stable',
        'title' => 'Stables',
        'new_title' => 'New Stablegrounds', // the add page's heading (others say "New Handler" etc.)
        'in_stable' => false,
        'fields' => [
            'description' => ['label' => 'Description', 'type' => 'textarea', 'max' => 20000, 'rows' => 8],
        ],
    ],
    'handlers' => [
        'table' => 'handlers',
        'one' => 'handler',
        'title' => 'Handlers',
        'in_stable' => true,
        'fields' => [
            'role' => ['label' => 'Role', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Trainer, Groom, Rider'],
            'bio' => ['label' => 'Bio', 'type' => 'textarea', 'max' => 20000, 'rows' => 8],
        ],
    ],
    'pets' => [
        'table' => 'pets',
        'one' => 'pet',
        'title' => 'Pets',
        'in_stable' => true,
        'fields' => [
            'species' => ['label' => 'Species', 'type' => 'text', 'max' => 80, 'placeholder' => 'e.g. Barn cat'],
            'bio' => ['label' => 'Bio', 'type' => 'textarea', 'max' => 20000, 'rows' => 8],
        ],
    ],
];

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
