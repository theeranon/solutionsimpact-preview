<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require('templates.manage');
App\TemplateVersionService::ensureSchema();

$id = (int) input('id');
$statement = db()->prepare('SELECT * FROM templates WHERE id = :id');
$statement->execute(['id' => $id]);
$template = $statement->fetch();
if (!$template) {
    http_response_code(404);
    exit('Template not found.');
}
if (($template['status'] ?? '') !== 'active') {
    http_response_code(409);
    exit('Historical template versions are read-only.');
}

$fieldTypes = setting_list('template_field_types', [
    'learner_full_name',
    'course_name',
    'instructor_name',
    'issue_date',
    'cert_no',
    'project_name',
    'custom',
]);

if (request_method('POST')) {
    App\Csrf::verify();
    try {
        $decoded = json_decode((string) input('fields_json'), true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new RuntimeException('Field positions are invalid.');
        }
        $fields = App\TemplateFields::normalize(
            $decoded,
            (float) $template['page_width_mm'],
            (float) $template['page_height_mm'],
            $fieldTypes
        );
        $version = (new App\TemplateVersionService())->createVersion($id, $fields, (int) $user['id']);
        flash('success', 'Template v' . $version['version'] . ' saved. Existing certificates keep their original version.');
        redirect('admin/template-edit.php?id=' . $version['id']);
    } catch (Throwable $exception) {
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to save template fields.');
        redirect('admin/template-edit.php?id=' . $id);
    }
}

$fields = json_decode((string) $template['fields_json'], true) ?: [];
render('admin/template-edit', compact('template', 'fields', 'fieldTypes') + ['title' => 'Template Editor']);
