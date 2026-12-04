<?php
// Breeds and the navbar's dropdown menus. Both live in the database and are edited by admins:
// breeds at /admin/breeds, the Stables and Breeds dropdowns at /admin/menus. Each breed's
// description is edited on its page (stored in the settings table as breed_description:<slug>).

const SEXES = ['Stallion', 'Mare', 'Gelding', 'Colt', 'Filly'];

// The breeds and menus the site started with: migration 17 copies them into the database.
// Don't edit these to change the site; use the admin pages.
const BREED_SEED = [
    'loshenka'  => 'Loshenka',
    'vasteuro'  => 'Vasteuro',
    'arph'      => 'American Royal Performance Horse',
    'fionnbarr' => 'Fionnbarr',
    'celtic-warlander' => 'Celtic Warlander',
    'sharnaei'  => "Shar'naei",
    'lyca'      => 'Lyca Mustang',
    'eshei'     => 'Eshei Arabian',
    'dc'        => 'Dungeon Coursers',
];
const NAV_SEED = [
    'stables' => [['link', 'Stables', '/stables'], ['divider'], ['link', 'Handlers', '/handlers'], ['link', 'Pets', '/pets']],
    'breeds'  => [['breed', 'loshenka'], ['breed', 'vasteuro'], ['breed', 'arph'], ['breed', 'fionnbarr'], ['breed', 'celtic-warlander'],
                  ['divider'], ['breed', 'sharnaei'], ['breed', 'lyca'], ['breed', 'eshei'], ['divider'], ['breed', 'dc']],
];

/** The editable dropdowns: key => the label shown in the navbar. */
const NAV_MENUS = ['stables' => 'Stables', 'breeds' => 'Breeds'];

/** SQL that fills the new breeds and nav_items tables (run once, by migration 17). */
function breed_seed_sql(PDO $pdo): string
{
    $sql = '';
    $i = 0;
    foreach (BREED_SEED as $slug => $name) {
        $sql .= sprintf("INSERT INTO breeds (slug, name, position) VALUES (%s, %s, %d);\n", $pdo->quote($slug), $pdo->quote($name), $i++);
    }
    foreach (NAV_SEED as $menu => $items) {
        foreach ($items as $pos => $item) {
            [$kind, $a, $b] = $item + [1 => null, 2 => null];
            [$label, $url, $breed] = match ($kind) { 'link' => [$a, $b, null], 'breed' => [null, null, $a], default => [null, null, null] };
            $sql .= sprintf("INSERT INTO nav_items (menu, position, kind, label, url, breed) VALUES (%s, %d, %s, %s, %s, %s);\n",
                $pdo->quote($menu), $pos, $pdo->quote($kind),
                $label === null ? 'NULL' : $pdo->quote($label), $url === null ? 'NULL' : $pdo->quote($url), $breed === null ? 'NULL' : $pdo->quote($breed));
        }
    }
    return $sql;
}

/** All breeds, slug => name, in the admin's order. */
function breeds(): array
{
    static $breeds = null;
    return $breeds ??= db()->query('SELECT slug, name FROM breeds ORDER BY position, id')->fetchAll(PDO::FETCH_KEY_PAIR);
}

/** A breed's name, or the slug itself if the breed is gone. */
function breed_name(?string $slug): string
{
    return breeds()[$slug] ?? (string) $slug;
}

/** A URL slug made from a breed name: "Shar'naei" -> "sharnaei", "Lyca Mustang" -> "lyca-mustang". */
function breed_slug_from(string $name): string
{
    $slug = strtolower(trim($name));
    $slug = str_replace(["'", '’'], '', $slug);
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
    return substr($slug, 0, 40) ?: 'breed';
}

/**
 * A dropdown's items, ready to show: ['divider' => true] or ['label' => ..., 'url' => ...].
 * Breed items take the breed's current name; a removed breed is skipped, and dividers at
 * the ends or next to each other are dropped.
 */
function nav_menu(string $menu): array
{
    $stmt = db()->prepare('SELECT kind, label, url, breed FROM nav_items WHERE menu = ? ORDER BY position');
    $stmt->execute([$menu]);
    $items = [];
    foreach ($stmt->fetchAll() as $row) {
        if ($row['kind'] === 'divider') {
            if ($items && !isset(end($items)['divider'])) $items[] = ['divider' => true];
        } elseif ($row['kind'] === 'breed') {
            if (isset(breeds()[$row['breed']])) $items[] = ['label' => breeds()[$row['breed']], 'url' => '/breeds/' . $row['breed']];
        } else {
            $items[] = ['label' => $row['label'], 'url' => $row['url']];
        }
    }
    if ($items && isset(end($items)['divider'])) array_pop($items);
    return $items;
}

/** A dropdown's rows as stored, for the editor: [kind, label, url, breed]. */
function nav_menu_rows(string $menu): array
{
    $stmt = db()->prepare('SELECT kind, label, url, breed FROM nav_items WHERE menu = ? ORDER BY position');
    $stmt->execute([$menu]);
    return $stmt->fetchAll();
}
