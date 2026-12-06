<?php
// Extra images on stables, handlers and pets: any number (up to PROFILE_IMAGES_MAX) besides the main
// image, each uploaded (a file here) or linked (shown from its own site, nothing stored), with an
// optional caption. On the profile page they show as a strip under the main image; clicking one
// shows it large (static/js/profile-gallery.js). A stable's banner is separate (one per stable).

const PROFILE_IMAGE_TABLES = ['stables' => ['stable_images', 'stable_id'], 'handlers' => ['handler_images', 'handler_id'], 'pets' => ['pet_images', 'pet_id']];
const PROFILE_IMAGES_MAX = 20;

function load_profile_images(string $slug, int $ownerId): array
{
    [$table, $column] = PROFILE_IMAGE_TABLES[$slug];
    $stmt = db()->prepare("SELECT id, image, image_url, caption FROM $table WHERE $column = ? ORDER BY position, id");
    $stmt->execute([$ownerId]);
    return $stmt->fetchAll();
}

/**
 * Reads the form's More images section against the saved rows: extra[id][caption|remove] for saved
 * images, the multi-file input extra_files[] and the link inputs extra_urls[] for new ones.
 * New uploads are saved right away. Returns [rows to keep then add (in order), saved rows removed,
 * new files (to delete again if the form isn't saved), errors].
 */
function parse_profile_images(array $saved): array
{
    $posted = is_array($_POST['extra'] ?? null) ? $_POST['extra'] : [];
    $rows = [];
    $removed = [];
    $newFiles = [];
    $errors = [];
    foreach ($saved as $row) {
        $in = $posted[$row['id']] ?? [];
        if (!empty($in['remove'])) { $removed[] = $row; continue; }
        $caption = trim((string) ($in['caption'] ?? $row['caption'] ?? ''));
        if (mb_strlen($caption) > 200) $errors[] = 'Captions can be at most 200 characters.';
        $rows[] = ['image' => $row['image'], 'image_url' => $row['image_url'], 'caption' => $caption ?: null];
    }

    foreach ((array) ($_POST['extra_urls'] ?? []) as $typed) {
        $typed = trim((string) $typed);
        if ($typed === '') continue;
        [$url, $error] = parse_image_url($typed);
        if ($error) { $errors[] = "An extra image link: $error"; continue; }
        $rows[] = ['image' => null, 'image_url' => $url, 'caption' => null];
    }

    // extra_files[] comes as name[], type[], tmp_name[]…: turn it into one array per file.
    $files = $_FILES['extra_files'] ?? null;
    foreach (is_array($files['name'] ?? null) ? array_keys($files['name']) : [] as $i) {
        $file = [];
        foreach ($files as $key => $values) $file[$key] = $values[$i];
        try {
            if ($name = save_character_image($file, 'An extra image')) {
                $newFiles[] = $name;
                $rows[] = ['image' => $name, 'image_url' => null, 'caption' => null];
            }
        } catch (RuntimeException $ex) {
            $errors[] = $ex->getMessage() . ' (' . e((string) $files['name'][$i]) . ')';
        }
    }

    if (count($rows) > PROFILE_IMAGES_MAX) $errors[] = 'A profile can have at most ' . PROFILE_IMAGES_MAX . ' extra images.';
    return [$rows, $removed, $newFiles, array_values(array_unique($errors))];
}

/** Replaces the owner's extra images with $rows (in order), then deletes the files of $removed. */
function save_profile_images(string $slug, int $ownerId, array $rows, array $removed): void
{
    [$table, $column] = PROFILE_IMAGE_TABLES[$slug];
    db()->prepare("DELETE FROM $table WHERE $column = ?")->execute([$ownerId]);
    $insert = db()->prepare("INSERT INTO $table ($column, position, image, image_url, caption) VALUES (?, ?, ?, ?, ?)");
    foreach (array_values($rows) as $i => $row) {
        $insert->execute([$ownerId, $i, $row['image'], $row['image_url'], $row['caption']]);
    }
    foreach ($removed as $row) delete_character_image($row['image']);
}

/** Deletes the files of an owner's extra images (before the owner itself is deleted). */
function delete_profile_image_files(string $slug, int $ownerId): void
{
    foreach (load_profile_images($slug, $ownerId) as $row) delete_character_image($row['image']);
}

/**
 * Everything to show for a profile: its main image first, then the extras, as [src, caption, alt]
 * (uploaded or linked).
 */
function profile_gallery(array $p, array $extras): array
{
    $gallery = [];
    if ($src = picture_src($p['image'] ?? null, $p['image_url'] ?? null)) $gallery[] = ['src' => $src, 'caption' => null];
    foreach ($extras as $row) {
        if ($src = picture_src($row['image'], $row['image_url'])) $gallery[] = ['src' => $src, 'caption' => $row['caption']];
    }
    return $gallery;
}
