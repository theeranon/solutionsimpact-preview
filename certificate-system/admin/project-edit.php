<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$projectId = (int) input('id');
App\Permissions::require('projects.manage', $projectId);
$statement = db()->prepare('SELECT * FROM projects WHERE id = :id');
$statement->execute(['id' => $projectId]);
$project = $statement->fetch();
if (!$project) {
    http_response_code(404);
    exit('Project not found.');
}
$templates = db()->query("SELECT id,name,orientation FROM templates WHERE status='active' ORDER BY name")->fetchAll();
$certificateTypes = setting_list('certificate_types', ['e-learning', 'workshop', 'skill qualification', 'certified rank']);
$projectStatuses = setting_list('project_statuses', ['draft', 'active', 'locked', 'archived']);

if (request_method('POST')) {
    App\Csrf::verify();
    $pdo = db();
    try {
        $name = trim((string) input('name'));
        $course = trim((string) input('course_name'));
        $instructor = trim((string) input('instructor_name'));
        $certificateType = (string) input('certificate_type');
        $status = (string) input('status');
        $issueDate = trim((string) input('issue_date'));
        $templateId = (int) input('default_template_id');
        if ($name === '' || mb_strlen($name) > 190 || $course === '' || mb_strlen($course) > 255) {
            throw new RuntimeException('Project name and course name are required and must fit their fields.');
        }
        if (mb_strlen($instructor) > 190 || !in_array($certificateType, $certificateTypes, true) || !in_array($status, $projectStatuses, true)) {
            throw new RuntimeException('Project configuration is invalid.');
        }
        if ($issueDate !== '') {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $issueDate);
            if (!$date || $date->format('Y-m-d') !== $issueDate) {
                throw new RuntimeException('Issue date is invalid.');
            }
        }
        if ($templateId > 0) {
            $templateCheck = $pdo->prepare("SELECT COUNT(*) FROM templates WHERE id = :id AND status = 'active'");
            $templateCheck->execute(['id' => $templateId]);
            if ((int) $templateCheck->fetchColumn() !== 1) {
                throw new RuntimeException('Default template is invalid.');
            }
        }
        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
        }
        $update = $pdo->prepare('UPDATE projects SET name=:name,certificate_type=:type,course_name=:course,instructor_name=:instructor,issue_date=:issue_date,default_template_id=:template,status=:status,updated_at=CURRENT_TIMESTAMP WHERE id=:id');
        $update->execute([
            'name' => $name,
            'type' => $certificateType,
            'course' => $course,
            'instructor' => $instructor !== '' ? $instructor : null,
            'issue_date' => $issueDate !== '' ? $issueDate : null,
            'template' => $templateId > 0 ? $templateId : null,
            'status' => $status,
            'id' => $projectId,
        ]);
        App\Audit::required($pdo, 'update_project', 'project', $projectId);
        $pdo->commit();
        flash('success', 'Project updated.');
        redirect('admin/project.php?id=' . $projectId);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$exception instanceof RuntimeException) {
            error_log('Project update failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to update the project.');
        redirect('admin/project-edit.php?id=' . $projectId);
    }
}

render('admin/project-edit', compact('project', 'templates', 'certificateTypes', 'projectStatuses') + ['title' => 'Edit Project']);
