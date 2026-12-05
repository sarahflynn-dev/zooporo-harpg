<?php
$user = require_approved();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/gallery/' . $params[0]);
}
csrf_check();

$stmt = db()->prepare('SELECT * FROM artworks WHERE id = ? AND user_id = ?');
$stmt->execute([$params[0], $user['id']]);
$a = $stmt->fetch() ?: not_found();

db()->prepare('DELETE FROM artworks WHERE id = ?')->execute([$a['id']]);
audit($user, 'deleted', 'gallery', $a['id'], $a['title']);
delete_record_images($a);
flash($a['title'] . ' was deleted.');
redirect('/gallery');
