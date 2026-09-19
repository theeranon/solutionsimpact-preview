<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$actor = App\Permissions::require('audit.view');
$actorProjectIds = App\Permissions::allowedProjectIds($actor);
$candidateLimit = $actorProjectIds === null ? 500 : 5000;

$usersById = [];
foreach (db()->query(
    'SELECT id, full_name, role, project_access_mode, project_ids_json FROM users'
) as $row) {
    $usersById[(int) $row['id']] = $row;
}

$clientsById = [];
foreach (db()->query(
    'SELECT id, name, project_ids_json FROM api_clients'
) as $row) {
    $clientsById[(int) $row['id']] = $row;
}

$statement = db()->prepare(
    'SELECT * FROM audit_logs ORDER BY id DESC LIMIT ' . $candidateLimit
);
$statement->execute();
$candidates = $statement->fetchAll();
$logs = [];

foreach ($candidates as $log) {
    $objectId = (int) ($log['object_id'] ?? 0);
    $object = match ($log['object_type']) {
        'user' => $usersById[$objectId] ?? null,
        'api_client' => $clientsById[$objectId] ?? null,
        default => null,
    };
    if (!App\Permissions::mayViewAuditObject(
        $actor,
        (string) $log['object_type'],
        $log['object_id'] ?? null,
        $object
    )) {
        continue;
    }

    $actorId = (int) ($log['actor_id'] ?? 0);
    $actorRecord = match ($log['actor_type']) {
        'user' => $usersById[$actorId] ?? null,
        'api_client' => $clientsById[$actorId] ?? null,
        default => null,
    };
    $actorVisible = App\Permissions::mayViewAuditActor(
        $actor,
        (string) $log['actor_type'],
        $actorRecord
    );
    $log['full_name'] = match (true) {
        !$actorVisible => 'Restricted actor',
        $log['actor_type'] === 'user' && $actorRecord !== null => (string) $actorRecord['full_name'],
        $log['actor_type'] === 'api_client' && $actorRecord !== null => (string) $actorRecord['name'],
        $log['actor_type'] === 'public' => 'Public',
        default => (string) $log['actor_type'],
    };
    $logs[] = $log;
    if (count($logs) === 500) {
        break;
    }
}

render('admin/audit-logs', compact('logs') + ['title' => 'Audit Logs']);
