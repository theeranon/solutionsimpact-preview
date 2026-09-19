<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$projectId = (int) input('project_id');
App\Permissions::require('certificates.print', $projectId);

try {
    $selection = trim((string) input('selection'));
    $certificateIds = read_print_selection($selection, $projectId);
    $certificates = certificate_print_rows($projectId, $certificateIds);
} catch (RuntimeException $exception) {
    http_response_code(422);
    exit(e($exception->getMessage()));
}

App\Audit::write('print_batch', 'project', $projectId, [
    'certificate_ids' => $certificateIds,
]);
require APP_ROOT . '/app/views/admin/print-pack.php';
