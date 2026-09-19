<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$projectId = (int) input('id');
$user = App\Permissions::require('projects.view', $projectId);
$projectStatement = db()->prepare('SELECT p.*,t.name AS template_name FROM projects p LEFT JOIN templates t ON t.id=p.default_template_id WHERE p.id=:id');
$projectStatement->execute(['id' => $projectId]);
$project = $projectStatement->fetch();
if (!$project) {
    http_response_code(404);
    exit('Project not found.');
}

if (request_method('POST')) {
    App\Csrf::verify();
    $action = (string) input('action');
    $pdo = db();
    try {
        if ($action === 'add_participant') {
            App\Permissions::require('projects.manage', $projectId);
            if (!in_array($project['status'], project_editable_statuses(), true)) {
                throw new RuntimeException('Participants cannot be added to a locked or archived project.');
            }
            $name = trim((string) input('full_name'));
            $email = trim((string) input('email'));
            $externalId = trim((string) input('external_id'));
            if ($name === '' || mb_strlen($name) > 190) {
                throw new RuntimeException('Full name is required and must not exceed 190 characters.');
            }
            if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
                throw new RuntimeException('Email is invalid.');
            }
            if (mb_strlen($externalId) > 190) {
                throw new RuntimeException('External ID must not exceed 190 characters.');
            }
            if (App\Database::driver() === 'sqlite') {
                $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            } else {
                $pdo->beginTransaction();
            }
            $statement = $pdo->prepare('INSERT INTO participants (project_id,full_name,email,external_id,status,created_at,updated_at) VALUES (:project,:name,:email,:external,:status,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
            $statement->execute([
                'project' => $projectId,
                'name' => $name,
                'email' => $email !== '' ? $email : null,
                'external' => $externalId !== '' ? $externalId : null,
                'status' => 'ready',
            ]);
            App\Audit::required($pdo, 'add_participant', 'project', $projectId, ['participant_id' => (int) $pdo->lastInsertId()]);
            $pdo->commit();
            flash('success', 'Participant added.');
        } elseif ($action === 'issue') {
            App\Permissions::require('certificates.issue', $projectId);
            $issued = (new App\CertificateService())->issueParticipants(
                $projectId,
                (array) ($_POST['participant_ids'] ?? []),
                'admin',
                null,
                (int) $user['id']
            );
            $approved = count(array_filter($issued, static fn(array $certificate): bool => $certificate['approved'] ?? false));
            flash('success', count($issued) . ' certificate(s) processed' . ($approved ? '; ' . $approved . ' approved.' : '.'));
        } elseif ($action === 'preview') {
            App\Permissions::require('certificates.print', $projectId);
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['participant_ids'] ?? [])), static fn(int $id): bool => $id > 0)));
            $limit = print_pack_limit();
            if (!$ids || count($ids) > $limit) {
                throw new RuntimeException('Select between 1 and ' . $limit . ' participants for one print pack.');
            }
            $holders = implode(',', array_fill(0, count($ids), '?'));
            $statement = db()->prepare(
                "SELECT id FROM certificates
                 WHERE project_id = ? AND participant_id IN ($holders)
                   AND status IN ('issued','issued_imported')
                 ORDER BY sequence_value"
            );
            $statement->execute([$projectId, ...$ids]);
            $certificateIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
            if (!$certificateIds) {
                throw new RuntimeException('Selected participants do not have printable certificates.');
            }
            $selection = store_print_selection($projectId, $certificateIds);
            redirect('admin/print-preview.php?project_id=' . $projectId . '&selection=' . $selection);
        } elseif ($action === 'override_template') {
            App\Permissions::require('projects.manage', $projectId);
            if (!in_array($project['status'], project_editable_statuses(), true)) {
                throw new RuntimeException('Templates cannot be changed on a locked or archived project.');
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['participant_ids'] ?? [])), static fn(int $id): bool => $id > 0)));
            $templateId = (int) input('template_id');
            if (!$ids || count($ids) > 5000 || $templateId < 1) {
                throw new RuntimeException('Select participants and a template.');
            }
            $templateCheck = db()->prepare("SELECT COUNT(*) FROM templates WHERE id = :id AND status = 'active'");
            $templateCheck->execute(['id' => $templateId]);
            if ((int) $templateCheck->fetchColumn() !== 1) {
                throw new RuntimeException('Template is invalid.');
            }
            $holders = implode(',', array_fill(0, count($ids), '?'));
            $countStatement = db()->prepare("SELECT COUNT(*) FROM participants WHERE project_id = ? AND id IN ($holders)");
            $countStatement->execute([$projectId, ...$ids]);
            if ((int) $countStatement->fetchColumn() !== count($ids)) {
                throw new RuntimeException('One or more participants do not belong to this project.');
            }
            if (App\Database::driver() === 'sqlite') {
                $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            } else {
                $pdo->beginTransaction();
            }
            $update = $pdo->prepare("UPDATE participants SET template_id=?,updated_at=CURRENT_TIMESTAMP WHERE project_id=? AND id IN ($holders)");
            $update->execute([$templateId, $projectId, ...$ids]);
            App\Audit::required($pdo, 'override_participant_template', 'project', $projectId, ['participant_ids' => $ids, 'template_id' => $templateId]);
            $pdo->commit();
            flash('success', 'Template override saved.');
        } elseif ($action === 'void') {
            App\Permissions::require('certificates.void', $projectId);
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['participant_ids'] ?? [])), static fn(int $id): bool => $id > 0)));
            if (!$ids || count($ids) > 5000) {
                throw new RuntimeException('Select between 1 and 5,000 participants to void.');
            }
            if (App\Database::driver() === 'sqlite') {
                $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            } else {
                $pdo->beginTransaction();
            }
            try {
                $holders = implode(',', array_fill(0, count($ids), '?'));
                $sql = "SELECT id,participant_id FROM certificates WHERE project_id=? AND participant_id IN ($holders) AND status<>'voided'";
                if (App\Database::driver() === 'mysql') {
                    $sql .= ' FOR UPDATE';
                }
                $certificateStatement = $pdo->prepare($sql);
                $certificateStatement->execute([$projectId, ...$ids]);
                $certificates = $certificateStatement->fetchAll();
                $certificateIds = array_map('intval', array_column($certificates, 'id'));
                $voidedParticipantIds = array_values(array_unique(array_map('intval', array_column($certificates, 'participant_id'))));
                if ($certificateIds) {
                    $certificateHolders = implode(',', array_fill(0, count($certificateIds), '?'));
                    $pdo->prepare("UPDATE certificates SET status='voided',voided_at=CURRENT_TIMESTAMP,updated_at=CURRENT_TIMESTAMP WHERE id IN ($certificateHolders)")->execute($certificateIds);
                    $participantHolders = implode(',', array_fill(0, count($voidedParticipantIds), '?'));
                    $pdo->prepare("UPDATE participants SET status='voided',updated_at=CURRENT_TIMESTAMP WHERE id IN ($participantHolders)")->execute($voidedParticipantIds);
                }
                App\Audit::required($pdo, 'void_certificate', 'project', $projectId, [
                    'participant_ids' => $voidedParticipantIds,
                    'certificate_ids' => $certificateIds,
                ]);
                $pdo->commit();
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $exception;
            }
            flash('success', count($certificateIds) . ' certificate(s) voided.');
        } else {
            throw new RuntimeException('Action is invalid.');
        }
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$exception instanceof RuntimeException) {
            error_log('Project action failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to complete the project action.');
    }
    redirect('admin/project.php?id=' . $projectId);
}

$participantsStatement = db()->prepare("SELECT p.*,c.id AS certificate_id,c.cert_no,c.status AS certificate_status FROM participants p LEFT JOIN certificates c ON c.participant_id=p.id AND c.status<>'voided' WHERE p.project_id=:id ORDER BY p.id DESC");
$participantsStatement->execute(['id' => $projectId]);
$participants = $participantsStatement->fetchAll();
$templates = db()->query("SELECT id,name FROM templates WHERE status='active' ORDER BY name")->fetchAll();
render('admin/project', compact('project', 'participants', 'templates') + ['title' => $project['name']]);
