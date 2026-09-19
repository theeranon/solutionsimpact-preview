<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$projectId = (int) input('project_id');
App\Permissions::require('certificates.print', $projectId);

$statement = db()->prepare('SELECT * FROM projects WHERE id = :id');
$statement->execute(['id' => $projectId]);
$project = $statement->fetch();
if (!$project) {
    http_response_code(404);
    exit('Project not found.');
}

$limit = print_pack_limit();
$selection = trim((string) input('selection'));
$page = max(1, (int) input('page', 1));
$isSelection = $selection !== '';
$total = 0;
$pageCount = 1;

try {
    if ($isSelection) {
        $certificateIds = read_print_selection($selection, $projectId);
        $total = count($certificateIds);
        $page = 1;
    } else {
        $count = db()->prepare(
            "SELECT COUNT(*) FROM certificates
             WHERE project_id = :project AND status IN ('issued','issued_imported')"
        );
        $count->execute(['project' => $projectId]);
        $total = (int) $count->fetchColumn();
        $pageCount = max(1, (int) ceil($total / $limit));
        $page = min($page, $pageCount);
        $offset = ($page - 1) * $limit;
        $ids = db()->prepare(
            "SELECT id FROM certificates
             WHERE project_id = :project AND status IN ('issued','issued_imported')
             ORDER BY sequence_value LIMIT {$limit} OFFSET {$offset}"
        );
        $ids->execute(['project' => $projectId]);
        $certificateIds = array_map('intval', $ids->fetchAll(PDO::FETCH_COLUMN));
    }

    $certificates = $certificateIds ? certificate_print_rows($projectId, $certificateIds) : [];
    $printToken = $certificateIds ? store_print_selection($projectId, $certificateIds) : null;
} catch (RuntimeException $exception) {
    flash('error', $exception->getMessage());
    redirect('admin/project.php?id=' . $projectId);
}

render('admin/print-preview', compact(
    'project',
    'certificates',
    'printToken',
    'page',
    'pageCount',
    'total',
    'limit',
    'isSelection'
) + ['title' => 'Print Preview']);
