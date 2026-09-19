<?php
declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/bootstrap.php';

$client = App\ApiAuth::client('verify');
$cert = strtoupper(trim((string) input('cert_no')));
[$projectScope, $scopeParams] = App\Permissions::apiClientProjectScope($client, 'c.project_id');

$statement = db()->prepare(
    "SELECT c.cert_no, c.learner_full_name, c.course_name, c.instructor_name,
            c.issue_date, c.certificate_type, c.status, p.project_code,
            p.name AS project_name
     FROM certificates c
     JOIN projects p ON p.id = c.project_id
     WHERE c.cert_no = ?
       AND c.status IN ('issued', 'issued_imported')
       AND {$projectScope}"
);
$statement->execute([$cert, ...$scopeParams]);
$certificate = $statement->fetch();

if (!$certificate) {
    App\ApiAuth::error(404, 'not_found', 'Certificate not found.');
}

App\ApiAuth::respond(200, ['ok' => true, 'certificate' => $certificate]);
