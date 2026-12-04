<?php
// A horse's prestige: a number on a scale from a minimum to a maximum (e.g. 400 on 0–1000), shown
// as a progress bar at the top of the Info tab. The number has a name ("XP", "Level") before or
// after it, and an optional rank shown in parentheses: "400 XP (Noble Merit)", "Level 4".

const PRESTIGE_LABEL_POSITIONS = ['suffix' => 'Suffix', 'prefix' => 'Prefix']; // suffix: "400 XP", prefix: "Level 4"

/**
 * Reads the prestige fields from the form. Returns [columns, errors]; the columns are all null
 * when no prestige was given, which hides the bar.
 */
function parse_prestige(array $post): array
{
    $raw = [];
    foreach (['value', 'min', 'max', 'label', 'position', 'rank'] as $field) {
        $raw[$field] = trim((string) ($post["prestige_$field"] ?? ''));
    }
    $empty = ['prestige' => null, 'prestige_min' => null, 'prestige_max' => null, 'prestige_label' => null, 'prestige_position' => null, 'prestige_rank' => null];
    if ($raw['value'] === '') return [$empty, []];

    $errors = [];
    $number = fn(string $s): ?int => preg_match('/^-?\d{1,9}$/', str_replace(',', '', $s)) ? (int) str_replace(',', '', $s) : null;
    $value = $number($raw['value']);
    $min = $raw['min'] === '' ? 0 : $number($raw['min']);
    $max = $raw['max'] === '' ? null : $number($raw['max']);
    if ($value === null) $errors[] = 'Prestige needs to be a whole number.';
    if ($min === null || ($raw['max'] !== '' && $max === null)) $errors[] = 'The prestige minimum and maximum need to be whole numbers.';
    if ($raw['max'] === '') $errors[] = 'Give the prestige a maximum, so the bar knows how full to be.';
    elseif ($min !== null && $max !== null && $max <= $min) $errors[] = 'The prestige maximum has to be more than the minimum.';
    if (mb_strlen($raw['label']) > 20) $errors[] = 'The prestige name can be at most 20 characters.';
    if (mb_strlen($raw['rank']) > 60) $errors[] = 'The rank can be at most 60 characters.';

    return [[
        'prestige' => $value,
        'prestige_min' => $min,
        'prestige_max' => $max,
        'prestige_label' => $raw['label'] ?: null,
        'prestige_position' => isset(PRESTIGE_LABEL_POSITIONS[$raw['position']]) ? $raw['position'] : 'suffix',
        'prestige_rank' => $raw['rank'] ?: null,
    ], $errors];
}

/**
 * The prestige to show for a horse row, or null: ['text' => "400 XP", 'rank' => ..., 'percent' => 0–100,
 * 'min' => "0", 'max' => "1,000"]. Values past either end fill the bar to that end.
 */
function prestige_display(array $c): ?array
{
    if (!isset($c['prestige']) || $c['prestige'] === null || $c['prestige_max'] === null) return null;
    $min = (int) $c['prestige_min'];
    $max = (int) $c['prestige_max'];
    $value = (int) $c['prestige'];
    $number = number_format($value);
    $label = $c['prestige_label'];
    $text = $label ? ($c['prestige_position'] === 'prefix' ? "$label $number" : "$number $label") : $number;
    $percent = $max > $min ? max(0, min(100, ($value - $min) / ($max - $min) * 100)) : 0;
    return ['text' => $text, 'rank' => $c['prestige_rank'], 'percent' => round($percent, 1), 'min' => number_format($min), 'max' => number_format($max), 'value' => $value];
}
