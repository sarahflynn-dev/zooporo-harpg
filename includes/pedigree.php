<?php
// A horse's lineage (three generations of ancestors) and its foals, each entry a name with an
// optional link. Entered on the horse form, shown in the Lineage and Foals tabs of the horse page.

/**
 * The lineage slots, depth first (the order of the pedigree table's cells). A slot's code reads
 * from the horse outward: "sd" is the sire's dam, "dss" the dam's sire's sire.
 */
const LINEAGE_SLOTS = ['s', 'ss', 'sss', 'ssd', 'sd', 'sds', 'sdd', 'd', 'ds', 'dss', 'dsd', 'dd', 'dds', 'ddd'];

/** "Sire", "Dam", or the short code (SS, SDD…) used on pedigrees. */
function lineage_label(string $slot): string
{
    return match ($slot) { 's' => 'Sire', 'd' => 'Dam', default => strtoupper($slot) };
}

/** The relation spelled out, e.g. "Sire's dam's sire", for tooltips and form labels. */
function lineage_relation(string $slot): string
{
    $words = array_map(fn($ch) => $ch === 's' ? 'sire' : 'dam', str_split($slot));
    return ucfirst(implode("'s ", $words));
}

/**
 * A typed web address made into a full https:// URL. Returns [url, error message or null];
 * the same rules as link rows (includes/links.php).
 */
function clean_entry_url(string $typed): array
{
    $url = trim($typed);
    if ($url === '') return [null, null];
    if (preg_match('#^/(?!/)[^\s<>"]{0,499}$#', $url)) {
        return [$url, null]; // a page on this site, e.g. /horses/12
    }
    if (!preg_match('#^[a-z][a-z0-9+.-]*://#i', $url)) {
        $url = 'https://' . $url; // "toyhou.se/123" -> "https://toyhou.se/123"
    }
    $parts = parse_url($url);
    if (!$parts || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])
        || !filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 500) {
        return [$url, "\"$typed\" isn't a valid web address."];
    }
    return [$url, null];
}

/**
 * Reads lineage[slot][name|url|phenotype|genotype] from the form. Returns [slot => entry (filled
 * slots only), errors]. The form fills empty names with "Unknown"; a slot that says only that is
 * left out, so it shows as an unknown ancestor.
 */
function parse_lineage(mixed $input): array
{
    $lineage = [];
    $errors = [];
    $input = is_array($input) ? $input : [];
    foreach (LINEAGE_SLOTS as $slot) {
        $name = trim((string) ($input[$slot]['name'] ?? ''));
        $typedUrl = trim((string) ($input[$slot]['url'] ?? ''));
        $phenotype = trim((string) ($input[$slot]['phenotype'] ?? ''));
        $genotype = trim((string) ($input[$slot]['genotype'] ?? ''));
        if ((strcasecmp($name, 'Unknown') === 0 || $name === '') && $typedUrl === '' && $phenotype === '' && $genotype === '') continue;
        [$url, $urlError] = clean_entry_url($typedUrl);
        if ($urlError) $errors[] = $urlError;
        if ($name === '') $name = 'Unknown'; // a phenotype or genotype alone is fine
        if (mb_strlen($name) > 80) $errors[] = 'Names in the lineage can be at most 80 characters.';
        if (mb_strlen($phenotype) > 200) $errors[] = 'A phenotype in the lineage can be at most 200 characters.';
        if (mb_strlen($genotype) > 300) $errors[] = 'A genotype in the lineage can be at most 300 characters.';
        $lineage[$slot] = ['name' => $name, 'url' => $url, 'phenotype' => $phenotype, 'genotype' => $genotype];
    }
    return [$lineage, array_values(array_unique($errors))];
}

function load_lineage(int $characterId): array
{
    $stmt = db()->prepare('SELECT slot, name, url, phenotype, genotype FROM character_lineage WHERE character_id = ?');
    $stmt->execute([$characterId]);
    $lineage = [];
    foreach ($stmt->fetchAll() as $row) $lineage[$row['slot']] = $row;
    return $lineage;
}

function save_lineage(int $characterId, array $lineage): void
{
    db()->prepare('DELETE FROM character_lineage WHERE character_id = ?')->execute([$characterId]);
    $insert = db()->prepare('INSERT INTO character_lineage (character_id, slot, name, url, phenotype, genotype) VALUES (?, ?, ?, ?, ?, ?)');
    foreach ($lineage as $slot => $entry) {
        $insert->execute([$characterId, $slot, $entry['name'], $entry['url'], ($entry['phenotype'] ?? '') ?: null, ($entry['genotype'] ?? '') ?: null]);
    }
}

/** Reads foals[n][name|sex|url|phenotype|genotype] from the form, skipping blank rows. Returns [foals, errors]. */
function parse_foal_rows(mixed $rows): array
{
    $foals = [];
    $errors = [];
    foreach (is_array($rows) ? $rows : [] as $row) {
        $foal = [];
        foreach (['name', 'sex', 'url', 'phenotype', 'genotype'] as $field) {
            $foal[$field] = trim((string) ($row[$field] ?? ''));
        }
        if ($foal['name'] === '' && $foal['url'] === '' && $foal['phenotype'] === '' && $foal['genotype'] === '') {
            continue; // blank row (a sex chosen on its own doesn't count)
        }
        if ($foal['name'] === '') $errors[] = 'Give every foal a name.';
        if (mb_strlen($foal['name']) > 80) $errors[] = 'Foal names can be at most 80 characters.';
        if ($foal['sex'] !== '' && !in_array($foal['sex'], SEXES, true)) $foal['sex'] = '';
        if (mb_strlen($foal['phenotype']) > 200) $errors[] = 'A foal\'s phenotype can be at most 200 characters.';
        if (mb_strlen($foal['genotype']) > 300) $errors[] = 'A foal\'s genotype can be at most 300 characters.';
        [$url, $urlError] = clean_entry_url($foal['url']);
        if ($urlError) $errors[] = $urlError;
        $foal['url'] = $url;
        $foals[] = $foal;
    }
    return [$foals, array_values(array_unique($errors))];
}

function load_foals(int $characterId): array
{
    $stmt = db()->prepare('SELECT name, sex, url, phenotype, genotype FROM character_foals WHERE character_id = ? ORDER BY position');
    $stmt->execute([$characterId]);
    return $stmt->fetchAll();
}

function save_foals(int $characterId, array $foals): void
{
    db()->prepare('DELETE FROM character_foals WHERE character_id = ?')->execute([$characterId]);
    $insert = db()->prepare('INSERT INTO character_foals (character_id, position, name, sex, url, phenotype, genotype) VALUES (?, ?, ?, ?, ?, ?, ?)');
    foreach (array_values($foals) as $i => $f) {
        $insert->execute([$characterId, $i, $f['name'], $f['sex'] ?: null, $f['url'], $f['phenotype'] ?: null, $f['genotype'] ?: null]);
    }
}

/**
 * Phenotype and genotype as HTML lines for a Bootstrap tooltip or popover (values escaped here;
 * escape the whole string again for the attribute). Empty when it has neither.
 */
function genetics_tip(?string $phenotype, ?string $genotype): string
{
    return implode('<br>', array_filter([
        $phenotype ? '<span class="tip-label">Phenotype</span> ' . e($phenotype) : null,
        $genotype ? '<span class="tip-label">Genotype</span> ' . e($genotype) : null,
    ]));
}

/**
 * The horses on this site, for filling in lineages and foals: [id, name, horse_id, show_name, sex,
 * breed, phenotype, genotype, lineage (slot => entry)], by name. Leaves out $exceptId (the horse
 * being edited).
 */
function site_horses_for_lineage(int $exceptId = 0): array
{
    $stmt = db()->prepare('SELECT id, name, horse_id, show_name, sex, breed, coat AS phenotype, genotype FROM characters WHERE id != ? ORDER BY name COLLATE NOCASE');
    $stmt->execute([$exceptId]);
    $horses = [];
    foreach ($stmt->fetchAll() as $h) $horses[$h['id']] = $h + ['breed_name' => breed_name($h['breed']), 'lineage' => []];
    foreach (db()->query('SELECT character_id, slot, name, url, phenotype, genotype FROM character_lineage') as $row) {
        if (isset($horses[$row['character_id']])) {
            $horses[$row['character_id']]['lineage'][$row['slot']] = ['name' => $row['name'], 'url' => $row['url'], 'phenotype' => $row['phenotype'], 'genotype' => $row['genotype']];
        }
    }
    return array_values($horses);
}

/**
 * The site horse something typed refers to: its Horse ID (with or without "#"), its name or its
 * show name, tried in that order, ignoring case. Null when nothing matches or two horses do.
 */
function find_site_horse(string $typed, array $siteHorses): ?array
{
    $key = mb_strtolower(trim($typed));
    if ($key === '' || $key === 'unknown') return null;
    $id = ltrim($key, '#');
    foreach ([fn($h) => $h['horse_id'] !== null && mb_strtolower($h['horse_id']) === $id,
              fn($h) => mb_strtolower($h['name']) === $key,
              fn($h) => $h['show_name'] !== null && mb_strtolower($h['show_name']) === $key] as $test) {
        $matches = array_values(array_filter($siteHorses, $test));
        if (count($matches) === 1) return $matches[0];
        if ($matches) return null; // two horses share it: don't guess
    }
    return null;
}

/**
 * Fills in lineage entries or foals that name a horse on this site (by name, ID or show name)
 * and have no link: links its page, uses its name, and fills an empty phenotype, genotype (and
 * for foals, sex) from it. This is what the form's autofill does, for when it didn't run.
 */
function link_entries_to_site_horses(array $entries, array $siteHorses, bool $withSex = false): array
{
    foreach ($entries as $key => $entry) {
        if ($entry['url'] || !($horse = find_site_horse($entry['name'], $siteHorses))) continue;
        $entries[$key]['url'] = '/horses/' . $horse['id'];
        $entries[$key]['name'] = $horse['name'];
        if (($entry['phenotype'] ?? '') === '') $entries[$key]['phenotype'] = (string) $horse['phenotype'];
        if (($entry['genotype'] ?? '') === '') $entries[$key]['genotype'] = (string) $horse['genotype'];
        if ($withSex && ($entry['sex'] ?? '') === '') $entries[$key]['sex'] = (string) $horse['sex'];
    }
    return $entries;
}

/** A name, linked when it has a URL (opens in a new tab). */
function entry_link(string $name, ?string $url): string
{
    return $url
        ? '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer nofollow">' . e($name) . '</a>'
        : e($name);
}
