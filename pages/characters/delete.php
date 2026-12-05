<?php
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/horses/' . $params[0]);
}
csrf_check();

$stmt = db()->prepare('SELECT id, name, image, thumb, thumb_source, base_image FROM characters WHERE id = ? AND user_id = ?');
$stmt->execute([$params[0], $user['id']]);
$c = $stmt->fetch() ?: not_found();

db()->prepare('DELETE FROM characters WHERE id = ?')->execute([$c['id']]);
audit($user, 'deleted', 'horses', $c['id'], $c['name']);
forget_subject('horses', $c['id']);
array_map('delete_character_image', [$c['image'], $c['thumb'], $c['thumb_source'], $c['base_image']]);
flash($c['name'] . ' was deleted.');
redirect('/horses');
