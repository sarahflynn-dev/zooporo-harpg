<?php
// /horses/mass-edit (admins): every horse's fields in one table, saved together. Each row has the
// short fields; its "More" panel has Personality, Other, Story and Links. Pictures, lineage, foals
// and prestige are edited on each horse's own edit page.
//
// The browser (static/js/mass-edit.js) posts only the rows that were changed, as h[id][field], so
// a big table stays under PHP's max_input_vars. Nothing is saved if any row has a problem, and a
// row changed by someone else since the page was opened isn't overwritten.
$user = require_admin();

$horses = [];
foreach (db()->query('SELECT c.*, u.username FROM characters c JOIN users u ON u.id = c.user_id ORDER BY c.name COLLATE NOCASE')->fetchAll() as $h) {
    $h['story'] = sanitize_literature((string) $h['story']); // older stories are plain text
    $h['other_info'] = sanitize_literature((string) ($h['other_info'] ?? ''));
    $h['links'] = load_links((int) $h['id']);
    $horses[(int) $h['id']] = $h;
}
// A horse can only be in one of its owner's stables.
$stablesByOwner = [];
foreach (db()->query('SELECT id, name, user_id FROM stables ORDER BY name COLLATE NOCASE')->fetchAll() as $s) {
    $stablesByOwner[(int) $s['user_id']][(int) $s['id']] = $s['name'];
}

$errors = [];
$edited = []; // id => the values posted for it (shown again when there are errors)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $posted = array_intersect_key(is_array($_POST['h'] ?? null) ? $_POST['h'] : [], $horses);

    // Horse IDs as they'll be after saving, so two rows can swap IDs but not share one.
    $finalIds = array_map(fn($h) => (string) $h['horse_id'], $horses);
    foreach ($posted as $id => $in) $finalIds[$id] = trim((string) ($in['horse_id'] ?? ''));

    $changes = [];
    foreach ($posted as $id => $in) {
        $saved = $horses[$id];
        $idTakenBy = function (string $hid) use ($id, $finalIds, $horses, $posted): ?string {
            foreach ($finalIds as $other => $otherHid) {
                if ($other !== $id && $otherHid !== '' && strcasecmp($otherHid, $hid) === 0) {
                    return trim((string) ($posted[$other]['name'] ?? '')) ?: $horses[$other]['name'];
                }
            }
            return null;
        };
        [$c, $rowErrors] = parse_horse_fields($in, $saved, $stablesByOwner[(int) $saved['user_id']] ?? [], $idTakenBy);
        [$c['links'], $linkErrors] = parse_link_rows($in['links'] ?? []);
        array_push($rowErrors, ...$linkErrors);
        if (($in['updated_at'] ?? '') !== $saved['updated_at']) {
            $rowErrors = ['it was changed somewhere else after this page was opened. Reload the page to see the changes, then edit it again.'];
        }
        $edited[$id] = $c;
        foreach ($rowErrors as $error) $errors[] = "{$saved['name']}: $error";

        // Saved only if something in it really changed (without JavaScript every row is posted).
        $norm = function (array $h): array {
            $out = [];
            foreach (['name', 'horse_id', 'show_name', 'stable_id', 'breed', 'sex', 'height', 'age', 'coat', 'genotype', 'personality', 'story', 'other_info', 'links'] as $f) {
                $out[$f] = is_array($h[$f] ?? null) ? json_encode($h[$f]) : (string) ($h[$f] ?? '');
            }
            return $out;
        };
        if ($norm($c) !== $norm($saved)) $changes[$id] = $c;
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        // Horse IDs are unique, so clear the ones being changed first: then two horses can swap IDs.
        $clear = $pdo->prepare('UPDATE characters SET horse_id = NULL WHERE id = ?');
        foreach ($changes as $id => $c) {
            if ((string) $c['horse_id'] !== (string) $horses[$id]['horse_id']) $clear->execute([$id]);
        }
        foreach ($changes as $id => $c) {
            save_horse_fields($id, $c);
            save_links($id, $c['links']);
            audit($user, 'edited', 'horses', $id, $c['name']);
        }
        $pdo->commit();
        flash(match (count($changes)) { 0 => 'Nothing changed.', 1 => reset($changes)['name'] . ' was updated.', default => count($changes) . ' horses were updated.' });
        redirect('/horses/mass-edit');
    }
}

$pageTitle = 'Mass Edit';
$mass = [
    'intro' => 'Every horse on the site, ' . count($horses) . ' in all. Change as many as you like, then save once; only the horses you changed are saved. Open <strong>More</strong> on a row for its personality, other info, story and links. Pictures, lineage, foals and prestige are on each horse’s own edit page.',
    'save' => 'Save changes',
    'upload' => false,
    'rows' => [],
];
foreach ($horses as $id => $saved) {
    $mass['rows'][] = ['key' => $id, 'saved' => $saved, 'stables' => $stablesByOwner[(int) $saved['user_id']] ?? [], 'dirty' => isset($edited[$id]),
        'h' => isset($edited[$id]) ? ['updated_at' => (string) ($_POST['h'][$id]['updated_at'] ?? '')] + $edited[$id] + ['links' => []] + $saved : $saved];
}
require __DIR__ . '/_mass_page.php';
