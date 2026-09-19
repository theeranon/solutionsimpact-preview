<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require('projects.manage');
$templates = db()->query("SELECT id,name,certificate_type,orientation FROM templates WHERE status='active' ORDER BY name")->fetchAll();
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
        $status = (string) input('status', $projectStatuses[0] ?? 'draft');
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
        $year = date('Y');
        $sequenceKey = 'project_' . $year;
        $sequencePrefix = 'PRJ-' . $year . '-';
        if (App\Database::driver() === 'mysql') {
            $pdo->prepare('INSERT IGNORE INTO number_sequences (sequence_key,prefix,padding,next_value,updated_at) VALUES (:key,:prefix,4,1,CURRENT_TIMESTAMP)')->execute(['key' => $sequenceKey, 'prefix' => $sequencePrefix]);
            $sequenceStatement = $pdo->prepare('SELECT * FROM number_sequences WHERE sequence_key = :key FOR UPDATE');
        } else {
            $pdo->prepare('INSERT OR IGNORE INTO number_sequences (sequence_key,prefix,padding,next_value,updated_at) VALUES (:key,:prefix,4,1,CURRENT_TIMESTAMP)')->execute(['key' => $sequenceKey, 'prefix' => $sequencePrefix]);
            $sequenceStatement = $pdo->prepare('SELECT * FROM number_sequences WHERE sequence_key = :key');
        }
        $sequenceStatement->execute(['key' => $sequenceKey]);
        $sequence = $sequenceStatement->fetch();
        if (!$sequence) {
            throw new RuntimeException('Project number sequence is unavailable.');
        }
        $value = (int) $sequence['next_value'];
        $code = $sequence['prefix'] . str_pad((string) $value, (int) $sequence['padding'], '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE number_sequences SET next_value = :next, updated_at = CURRENT_TIMESTAMP WHERE sequence_key = :key')->execute(['next' => $value + 1, 'key' => $sequenceKey]);

        $statement = $pdo->prepare('INSERT INTO projects (project_code,name,certificate_type,course_name,instructor_name,issue_date,default_template_id,status,created_by,created_at,updated_at) VALUES (:code,:name,:type,:course,:instructor,:issue_date,:template,:status,:user,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)');
        $statement->execute([
            'code' => $code,
            'name' => $name,
            'type' => $certificateType,
            'course' => $course,
            'instructor' => $instructor !== '' ? $instructor : null,
            'issue_date' => $issueDate !== '' ? $issueDate : null,
            'template' => $templateId > 0 ? $templateId : null,
            'status' => $status,
            'user' => $user['id'],
        ]);
        $id = (int) $pdo->lastInsertId();
        App\Audit::required($pdo, 'create_project', 'project', $id, ['project_code' => $code]);
        $pdo->commit();
        redirect('admin/project.php?id=' . $id);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$exception instanceof RuntimeException) {
            error_log('Project creation failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to create the project.');
    }
}

render('admin/project-form', compact('templates', 'certificateTypes', 'projectStatuses') + ['title' => 'Create Project']);
