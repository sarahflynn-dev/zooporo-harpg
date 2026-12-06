<?php
$user = require_approved();
$slug = $params[0];
$type = PROFILE_TYPES[$slug];
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect("/$slug/{$params[1]}");
}
csrf_check();

$stmt = db()->prepare("SELECT * FROM {$type['table']} WHERE id = ? AND user_id = ?");
$stmt->execute([$params[1], $user['id']]);
$p = $stmt->fetch() ?: not_found();

delete_profile_image_files($slug, (int) $p['id']); // the rows go with the record (ON DELETE CASCADE)
// For a stable, the database unassigns its horses, handlers and pets (ON DELETE SET NULL).
db()->prepare("DELETE FROM {$type['table']} WHERE id = ?")->execute([$p['id']]);
audit($user, 'deleted', $slug, $p['id'], $p['name']);
if (isset(SUBJECT_TYPES[$slug])) forget_subject($slug, $p['id']);
delete_record_images($p);
delete_character_image($p['banner_image'] ?? null); // a stable's banner
flash($p['name'] . ' was deleted.');
redirect("/$slug");
