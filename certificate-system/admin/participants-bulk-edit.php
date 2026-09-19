<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$projectId = (int) input('project_id');
$user = App\Permissions::require('projects.manage', $projectId);

$projectStatement = db()->prepare('SELECT * FROM projects WHERE id = :id');
$projectStatement->execute(['id' => $projectId]);
$project = $projectStatement->fetch();
if (!$project) {
    http_response_code(404);
    exit('Project not found.');
}
if (!in_array($project['status'], project_editable_statuses(), true)) {
    flash('error', 'Participants cannot be edited in a locked or archived project.');
    redirect('admin/project.php?id=' . $projectId);
}
if (!request_method('POST')) {
    redirect('admin/project.php?id=' . $projectId);
}

App\Csrf::verify();
$participantIds = array_values(array_unique(array_filter(
    array_map('intval', (array) ($_POST['participant_ids'] ?? [])),
    static fn (int $id): bool => $id > 0
)));
if (!$participantIds || count($participantIds) > 500) {
    flash('error', 'Select between 1 and 500 participants to edit.');
    redirect('admin/project.php?id=' . $projectId);
}

$holders = implode(',', array_fill(0, count($participantIds), '?'));
$participantStatement = db()->prepare(
    "SELECT * FROM participants WHERE project_id = ? AND id IN ($holders) ORDER BY id"
);
$participantStatement->execute([$projectId, ...$participantIds]);
$participants = $participantStatement->fetchAll();
if (count($participants) !== count($participantIds)) {
    http_response_code(403);
    exit('Access denied.');
}

$templates = db()->query("SELECT id,name FROM templates WHERE status='active' ORDER BY name,version DESC")->fetchAll();
$templateIds = array_map('intval', array_column($templates, 'id'));

if ((string) input('action') === 'save') {
    $submitted = is_array($_POST['participants'] ?? null) ? $_POST['participants'] : [];
    $updates = [];
    $externalIds = [];

    try {
        foreach ($participants as $participant) {
            $id = (int) $participant['id'];
            $row = is_array($submitted[$id] ?? null) ? $submitted[$id] : null;
            if ($row === null) {
                throw new RuntimeException('Participant data is incomplete.');
            }
            $name = trim((string) ($row['full_name'] ?? ''));
            $email = trim((string) ($row['email'] ?? ''));
            $externalId = trim((string) ($row['external_id'] ?? ''));
            $templateId = (int) ($row['template_id'] ?? 0);

            if ($name === '' || mb_strlen($name) > 190) {
                throw new RuntimeException('Every participant needs a name of at most 190 characters.');
            }
            if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                throw new RuntimeException('One or more email addresses are invalid.');
            }
            if (mb_strlen($externalId) > 190) {
                throw new RuntimeException('External IDs must not exceed 190 characters.');
            }
            if ($templateId > 0 && !in_array($templateId, $templateIds, true)) {
                throw new RuntimeException('One or more templates are invalid.');
            }
            if ($externalId !== '') {
                $externalKey = mb_strtolower($externalId);
                if (isset($externalIds[$externalKey])) {
                    throw new RuntimeException('External IDs must be unique inside the project.');
                }
                $externalIds[$externalKey] = $id;
            }

            $updates[$id] = [
                'full_name' => $name,
                'email' => $email !== '' ? $email : null,
                'external_id' => $externalId !== '' ? $externalId : null,
                'template_id' => $templateId > 0 ? $templateId : null,
            ];
        }

        $existingStatement = db()->prepare(
            "SELECT id,external_id FROM participants WHERE project_id = ? AND id NOT IN ($holders) AND external_id IS NOT NULL"
        );
        $existingStatement->execute([$projectId, ...$participantIds]);
        foreach ($existingStatement as $existing) {
            if (isset($externalIds[mb_strtolower((string) $existing['external_id'])])) {
                throw new RuntimeException('An External ID is already used by another participant in this project.');
            }
        }

        $pdo = db();
        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
        }
        try {
            $pdo->prepare("UPDATE participants SET external_id = NULL WHERE project_id = ? AND id IN ($holders)")
                ->execute([$projectId, ...$participantIds]);
            $update = $pdo->prepare(
                'UPDATE participants SET full_name=:name,email=:email,external_id=:external,template_id=:template,updated_at=CURRENT_TIMESTAMP WHERE id=:id AND project_id=:project'
            );
            foreach ($updates as $id => $row) {
                $update->execute([
                    'name' => $row['full_name'],
                    'email' => $row['email'],
                    'external' => $row['external_id'],
                    'template' => $row['template_id'],
                    'id' => $id,
                    'project' => $projectId,
                ]);
            }
            App\Audit::required($pdo, 'bulk_edit_participants', 'project', $projectId, [
                'participant_ids' => $participantIds,
                'count' => count($participantIds),
            ]);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
        flash('success', count($participantIds) . ' participant(s) updated. Issued certificates were not changed.');
    } catch (Throwable $exception) {
        if (!$exception instanceof RuntimeException) {
            error_log('Bulk participant update failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to update participants.');
    }
    redirect('admin/project.php?id=' . $projectId);
}

render('admin/participants-bulk-edit', compact('project', 'participants', 'templates', 'participantIds') + [
    'title' => 'Bulk Edit Participants',
]);
