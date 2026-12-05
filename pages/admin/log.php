<?php
// Admin-only: who added, edited or deleted horses, stables, handlers and pets (newest first).
// ?user=<username> or ?type=horses|stables|handlers|pets narrows the list.
require_admin();

$where = [];
$args = [];
$filterUser = trim((string) ($_GET['user'] ?? ''));
$filterType = (string) ($_GET['type'] ?? '');
if ($filterUser !== '') {
    $where[] = 'l.username = ? COLLATE NOCASE';
    $args[] = $filterUser;
}
if (isset(AUDIT_TYPES[$filterType])) {
    $where[] = 'l.entity_type = ?';
    $args[] = $filterType;
}
const AUDIT_PAGE = 100;
$page = max(1, (int) ($_GET['page'] ?? 1));

// The record's current name and whether it still exists, so live records can be linked.
$stmt = db()->prepare('SELECT l.*, COALESCE(c.id, s.id, h.id, p.id, g.id) AS live_id
    FROM audit_log l
    LEFT JOIN characters c ON l.entity_type = \'horses\' AND c.id = l.entity_id
    LEFT JOIN stables s ON l.entity_type = \'stables\' AND s.id = l.entity_id
    LEFT JOIN handlers h ON l.entity_type = \'handlers\' AND h.id = l.entity_id
    LEFT JOIN pets p ON l.entity_type = \'pets\' AND p.id = l.entity_id
    LEFT JOIN artworks g ON l.entity_type = \'gallery\' AND g.id = l.entity_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY l.created_at DESC, l.id DESC LIMIT ' . (AUDIT_PAGE + 1) . ' OFFSET ' . (($page - 1) * AUDIT_PAGE));
$stmt->execute($args);
$rows = $stmt->fetchAll();
$hasMore = count($rows) > AUDIT_PAGE;
$rows = array_slice($rows, 0, AUDIT_PAGE);

$pageTitle = 'Audit log';
?>
<section class="page-section">
	<h1 class="display page-title mb-3">Admin</h1>
	<?php require __DIR__ . '/_nav.php'; ?>

	<form method="get" class="d-flex flex-wrap gap-2 align-items-end mb-4 audit-filter">
		<div>
			<label class="caps form-label" for="f-user">User</label>
			<input class="form-control form-control-sm" id="f-user" name="user" value="<?= e($filterUser) ?>" placeholder="any" />
		</div>
		<div>
			<label class="caps form-label" for="f-type">Type</label>
			<select class="form-select form-select-sm" id="f-type" name="type">
				<option value="">All</option>
				<?php foreach (AUDIT_TYPES as $key => $label): ?>
					<option value="<?= $key ?>" <?= $key === $filterType ? 'selected' : '' ?>><?= $key === 'gallery' ? 'Gallery' : $label . 's' ?></option>
				<?php endforeach ?>
			</select>
		</div>
		<button class="btn-site btn-sm" type="submit">Filter</button>
		<?php if ($filterUser !== '' || $filterType !== ''): ?><a class="btn-site btn-sm btn-ghost" href="/admin/log">Clear</a><?php endif ?>
	</form>

	<?php if (!$rows): ?>
		<p>Nothing logged<?= $where ? ' for this filter' : ' yet' ?>.</p>
	<?php else: ?>
		<div class="table-responsive">
			<table class="table admin-table align-middle">
				<thead><tr><th>When (UTC)</th><th>User</th><th>Action</th><th>Type</th><th>Name</th></tr></thead>
				<tbody>
					<?php foreach ($rows as $r): ?>
						<tr>
							<td class="text-nowrap"><?= e(date('M j, Y H:i', strtotime($r['created_at']))) ?></td>
							<td><a href="/admin/log?user=<?= e(urlencode($r['username'])) ?>"><?= e($r['username']) ?></a></td>
							<td><span class="caps audit-action audit-<?= e(str_replace(' ', '-', $r['action'])) ?>"><?= e($r['action']) ?></span></td>
							<td><?= e(AUDIT_TYPES[$r['entity_type']] ?? $r['entity_type']) ?></td>
							<td><?= $r['entity_type'] === 'accounts' ? e($r['entity_name']) : ($r['live_id'] ? '<a href="/' . e($r['entity_type']) . '/' . (int) $r['entity_id'] . '">' . e($r['entity_name']) . '</a>' : e($r['entity_name']) . ' <span class="opacity-50">(gone)</span>') ?></td>
						</tr>
					<?php endforeach ?>
				</tbody>
			</table>
		</div>
		<?php if ($page > 1 || $hasMore): ?>
			<div class="d-flex gap-3 mt-3 caps">
				<?php $base = array_filter(['user' => $filterUser, 'type' => $filterType], 'strlen'); ?>
				<?php if ($page > 1): ?><a href="/admin/log?<?= e(http_build_query($base + ['page' => $page - 1])) ?>">← Newer</a><?php endif ?>
				<?php if ($hasMore): ?><a href="/admin/log?<?= e(http_build_query($base + ['page' => $page + 1])) ?>">Older →</a><?php endif ?>
			</div>
		<?php endif ?>
	<?php endif ?>
</section>
