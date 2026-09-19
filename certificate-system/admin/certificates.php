<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require('certificates.view');
$q = trim((string) input('q'));
[$projectScope, $params] = App\Permissions::projectScope($user, 'c.project_id');
$conditions = [$projectScope];

if ($q !== '') {
    $conditions[] = '(c.cert_no LIKE ? OR c.learner_full_name LIKE ? OR p.project_code LIKE ?)';
    $search = '%' . $q . '%';
    array_push($params, $search, $search, $search);
}

$statement = db()->prepare(
    'SELECT c.*, p.project_code, p.name AS project_name
     FROM certificates c
     JOIN projects p ON p.id = c.project_id
     WHERE ' . implode(' AND ', $conditions) . '
     ORDER BY c.sequence_value DESC
     LIMIT 500'
);
$statement->execute($params);
$certificates = $statement->fetchAll();

render('admin/certificates', compact('certificates', 'q') + ['title' => 'Certificates']);
