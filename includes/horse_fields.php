<?php
// A horse's own fields (everything but its pictures, links, lineage, foals and prestige), read
// and checked the same way by the horse form (pages/characters/form.php) and the admin mass edit
// (pages/characters/mass_edit.php).

const HORSE_TEXT_LIMITS = ['name' => 80, 'show_name' => 120, 'height' => 30, 'age' => 40, 'coat' => 200, 'genotype' => 300, 'personality' => 2000];
const HORSE_FIELD_LABELS = ['coat' => 'Phenotype', 'show_name' => 'Show name']; // the coat column is labeled Phenotype

/**
 * Reads the posted fields $in into the horse $c. $stables are the stables it may be in (its
 * owner's: id => name). $idTakenBy(horse ID) names the other horse already using that Horse ID,
 * or null. Returns [$c, error messages].
 */
function parse_horse_fields(array $in, array $c, array $stables, callable $idTakenBy): array
{
    $errors = [];
    foreach (['name', 'show_name', 'breed', 'sex', 'height', 'age', 'coat', 'genotype', 'personality'] as $field) {
        $c[$field] = trim((string) ($in[$field] ?? ''));
        if (isset(HORSE_TEXT_LIMITS[$field]) && mb_strlen($c[$field]) > HORSE_TEXT_LIMITS[$field]) {
            $errors[] = (HORSE_FIELD_LABELS[$field] ?? ucfirst($field)) . ' can be at most ' . HORSE_TEXT_LIMITS[$field] . ' characters.';
        }
    }
    $c['story'] = sanitize_literature((string) ($in['story'] ?? ''));
    $c['other_info'] = sanitize_literature((string) ($in['other_info'] ?? ''));
    if ($c['other_info'] && mb_strlen(html_entity_decode(strip_tags($c['other_info']), ENT_QUOTES | ENT_HTML5)) > 10000) {
        $errors[] = 'Other can be at most 10,000 characters.';
    }
    if ($c['story'] && mb_strlen(html_entity_decode(strip_tags($c['story']), ENT_QUOTES | ENT_HTML5)) > 20000) {
        $errors[] = 'The story can be at most 20,000 characters.';
    }
    [$c['stable_id'], $stableError] = parse_stable_choice($in['stable_id'] ?? '', $stables);
    if ($stableError) $errors[] = $stableError;

    if ($c['name'] === '') $errors[] = 'Give the horse a name.';
    $c['horse_id'] = trim((string) ($in['horse_id'] ?? ''));
    if ($c['horse_id'] !== '') {
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._#-]{0,39}$/', $c['horse_id'])) {
            $errors[] = 'The Horse ID can have up to 40 letters, numbers, dots, dashes, underscores or #, with no spaces.';
        } elseif ($other = $idTakenBy($c['horse_id'])) {
            $errors[] = "The Horse ID {$c['horse_id']} is already used by $other.";
        }
    }
    if (!isset(breeds()[$c['breed']])) $errors[] = 'Choose a breed.';
    if ($c['sex'] !== '' && !in_array($c['sex'], SEXES, true)) $errors[] = 'Choose a valid sex.';
    return [$c, $errors];
}

/** The other horse (by name) using a Horse ID, ignoring case; null when it's free. */
function horse_id_taken_by(string $horseId, int $exceptId): ?string
{
    $taken = db()->prepare('SELECT name FROM characters WHERE horse_id = ? COLLATE NOCASE AND id != ?');
    $taken->execute([$horseId, $exceptId]);
    return $taken->fetchColumn() ?: null;
}

/** Saves the fields parse_horse_fields() read (not pictures, links, lineage, foals or prestige). */
function save_horse_fields(int $id, array $c): void
{
    db()->prepare('UPDATE characters SET name = ?, horse_id = ?, show_name = ?, stable_id = ?, breed = ?, sex = ?, height = ?, age = ?, coat = ?, genotype = ?,
        personality = ?, story = ?, other_info = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
        ->execute([$c['name'], $c['horse_id'] ?: null, $c['show_name'] ?: null, $c['stable_id'], $c['breed'], $c['sex'] ?: null, $c['height'] ?: null, $c['age'] ?: null,
            $c['coat'] ?: null, $c['genotype'] ?: null, $c['personality'] ?: null, $c['story'] ?: null, $c['other_info'] ?: null, $id]);
}
