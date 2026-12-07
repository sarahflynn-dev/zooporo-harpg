<?php
// /horses/mass-upload (admins): add several new horses at once, in the same table as Mass Edit
// (pages/characters/_mass_page.php). Each row can have a picture, a different picture to cut the
// thumbnail from, and a base artwork, each uploaded or linked. The thumbnail is cut from the middle
// (change it later on the horse's own edit page). The new horses
// belong to the admin adding them. Blank rows are skipped; nothing is added if any row has a problem.
$user = require_admin();
$stables = user_stables($user['id']);
$blank = ['name' => '', 'horse_id' => '', 'show_name' => '', 'breed' => '', 'stable_id' => null, 'sex' => '', 'age' => '', 'height' => '', 'coat' => '',
          'genotype' => '', 'personality' => '', 'other_info' => '', 'story' => '', 'links' => [], 'image_url' => '', 'thumb_url' => '', 'base_url' => ''];
// A new horse's pictures: field prefix => label. Files come as {prefix}_{row key}, links as h[key][{prefix}_url].
$pictures = ['image' => 'Picture', 'thumb' => 'Thumbnail picture', 'base' => 'Base artwork'];
$startRows = 3; // blank rows on a fresh page

$errors = [];
$rows = []; // key => values, shown again when there are errors
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $posted = is_array($_POST['h'] ?? null) ? $_POST['h'] : [];
    $hasFile = fn(string $key, string $kind) => ($_FILES["{$kind}_$key"]['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    $anyFile = fn(string $key) => (bool) array_filter(array_keys($pictures), fn($kind) => $hasFile($key, $kind));
    $isBlank = function (array $in): bool {
        foreach ($in as $field => $value) {
            if ($field === 'links') {
                foreach ((array) $value as $link) if (trim(implode('', array_map('strval', (array) $link))) !== '') return false;
            } elseif (trim(strip_tags((string) $value)) !== '') {
                return false;
            }
        }
        return true;
    };

    // Horse IDs typed in this batch, so two new horses can't share one.
    $batchIds = [];
    foreach ($posted as $key => $in) {
        $key = (string) $key;
        if (!preg_match('/^n\d{1,6}$/', $key) || !is_array($in) || ($isBlank($in) && !$anyFile($key))) continue;
        $batchIds[$key] = trim((string) ($in['horse_id'] ?? ''));
    }

    $new = [];
    foreach (array_keys($batchIds) as $key) {
        $in = $posted[$key];
        $idTakenBy = function (string $hid) use ($key, $batchIds, $posted): ?string {
            foreach ($batchIds as $other => $otherHid) {
                if ($other !== $key && strcasecmp($otherHid, $hid) === 0) return trim((string) ($posted[$other]['name'] ?? '')) ?: 'another new horse';
            }
            return horse_id_taken_by($hid, 0);
        };
        [$c, $rowErrors] = parse_horse_fields($in, $blank, $stables, $idTakenBy);
        [$c['links'], $linkErrors] = parse_link_rows($in['links'] ?? []);
        array_push($rowErrors, ...$linkErrors);
        foreach ($pictures as $kind => $what) {
            $c["{$kind}_url"] = trim((string) ($in["{$kind}_url"] ?? ''));
            if ($c["{$kind}_url"] !== '' && !$hasFile($key, $kind)) {
                [, $urlError] = parse_image_url($c["{$kind}_url"]);
                if ($urlError) $rowErrors[] = "$what: $urlError";
            }
        }
        $rows[$key] = $c;
        $name = $c['name'] !== '' ? $c['name'] : 'Row ' . ((int) substr($key, 1) + 1); // its place on the page
        foreach ($rowErrors as $error) $errors[] = "$name: $error";
        $new[$key] = $c;
    }
    if (!$new && !$errors) $errors[] = 'Fill in at least one horse.';

    // Pictures, only once everything else is fine (a failed batch doesn't keep any files).
    $made = []; // files made in this request, deleted again if anything fails
    if (!$errors) {
        foreach ($new as $key => $c) {
            $name = $c['name'];
            try {
                // Each picture: [file, link], a file winning over a link.
                $got = [];
                foreach ($pictures as $kind => $what) {
                    if ($hasFile($key, $kind)) {
                        $made[] = $file = save_character_image($_FILES["{$kind}_$key"], "$name: $what");
                        $got[$kind] = [$file, null];
                    } else {
                        $got[$kind] = [null, $c["{$kind}_url"] !== '' ? parse_image_url($c["{$kind}_url"])[0] : null];
                    }
                }
                // The thumbnail is cut from the thumbnail picture, else the main one.
                $from = ($got['thumb'][0] || $got['thumb'][1]) ? 'thumb' : 'image';
                [$file, $url] = $got[$from];
                $thumb = $crop = null;
                if ($file || $url) {
                    $path = $file ? UPLOAD_DIR . '/' . $file : fetch_remote_image($url, "$name: {$pictures[$from]}");
                    [$thumb, $usedCrop] = make_thumbnail_from_path($path, null);
                    $made[] = $thumb;
                    $crop = json_encode($usedCrop);
                }
                $new[$key]['pictures'] = [
                    'image' => $got['image'][0], 'image_url' => $got['image'][1],
                    'thumb_source' => $got['thumb'][0], 'thumb_source_url' => $got['thumb'][1],
                    'thumb' => $thumb, 'thumb_crop' => $crop,
                    'base_image' => $got['base'][0], 'base_image_url' => $got['base'][1],
                ];
            } catch (RuntimeException $ex) {
                $errors[] = $ex->getMessage();
            }
        }
        if ($errors) array_map('delete_character_image', $made);
    }

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        foreach ($new as $c) {
            $columns = array_keys($c['pictures']);
            $pdo->prepare('INSERT INTO characters (user_id, name, breed, ' . implode(', ', $columns) . ') VALUES (?, ?, ?' . str_repeat(', ?', count($columns)) . ')')
                ->execute([$user['id'], $c['name'], $c['breed'], ...array_values($c['pictures'])]);
            $id = (int) $pdo->lastInsertId();
            save_horse_fields($id, $c);
            save_links($id, $c['links']);
            audit($user, 'added', 'horses', $id, $c['name']);
        }
        $pdo->commit();
        flash(count($new) === 1 ? reset($new)['name'] . ' was added.' : count($new) . ' horses were added.');
        redirect('/horses');
    }
    if (array_filter(array_keys($rows), $anyFile)) {
        $errors[] = 'Pictures you chose as files need to be chosen again (links are kept).';
    }
}

$pageTitle = 'Mass Upload';
$mass = [
    'intro' => 'Add several new horses at once. Fill in a row for each (blank rows are skipped) and add more rows as you need them. Each picture can be a file or a link. The thumbnail is cut from the middle of the Thumbnail picture if you give one, else of the main Picture; you can adjust it later on the horse’s own edit page. Open <strong>More</strong> on a row for its personality, other info, story and links. The new horses are yours.',
    'save' => 'Add horses',
    'upload' => true,
    'blank' => $blank,
    'stables' => $stables,
    'rows' => [],
];
foreach ($rows ?: array_fill_keys(array_map(fn($i) => "n$i", range(0, $startRows - 1)), null) as $key => $c) {
    $mass['rows'][] = ['key' => $key, 'h' => $c ?? $blank, 'stables' => $stables, 'saved' => null, 'dirty' => $c !== null];
}
require __DIR__ . '/_mass_page.php';
