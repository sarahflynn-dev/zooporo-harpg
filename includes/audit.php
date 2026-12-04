<?php
// Admin-only audit log: who added, edited or deleted a horse, stable, handler, pet or gallery piece.
// Shown at /admin/log; public pages no longer say who added a record.

const AUDIT_TYPES = ['horses' => 'Horse', 'stables' => 'Stable', 'handlers' => 'Handler', 'pets' => 'Pet', 'gallery' => 'Artwork', 'accounts' => 'Account'];

/** Records one action. $type is a key of AUDIT_TYPES; $action is added, edited or deleted (for accounts: made admin or removed admin). */
function audit(array $user, string $action, string $type, int $id, string $name): void
{
    db()->prepare('INSERT INTO audit_log (user_id, username, action, entity_type, entity_id, entity_name) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$user['id'], $user['username'], $action, $type, $id, $name]);
}
