<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require('projects.view');
[$projectScope, $projectParams] = App\Permissions::projectScope($user, 'p.id');
[$certificateScope, $certificateParams] = App\Permissions::projectScope($user, 'c.project_id');

$projectsStatement = db()->prepare(
    "SELECT p.*,
            t.name AS template_name,
            (SELECT COUNT(*)
             FROM certificates issued
             WHERE issued.project_id = p.id
               AND issued.status IN ('issued','issued_imported')) AS issued_count
     FROM projects p
     LEFT JOIN templates t ON t.id = p.default_template_id
     WHERE $projectScope
     ORDER BY p.id DESC"
);
$projectsStatement->execute($projectParams);
$projects = $projectsStatement->fetchAll();

$todaySql = App\Database::driver() === 'sqlite'
    ? "DATE(c.issued_at)=DATE('now')"
    : 'DATE(c.issued_at)=CURRENT_DATE';

$lastCertificate = db()->prepare(
    "SELECT c.cert_no FROM certificates c WHERE $certificateScope ORDER BY c.sequence_value DESC LIMIT 1"
);
$lastCertificate->execute($certificateParams);

$issuedToday = db()->prepare(
    "SELECT COUNT(*) FROM certificates c
     WHERE $certificateScope AND $todaySql AND c.status IN ('issued','issued_imported')"
);
$issuedToday->execute($certificateParams);

$pendingReview = db()->prepare(
    "SELECT COUNT(*) FROM certificates c WHERE $certificateScope AND c.status = 'pending_review'"
);
$pendingReview->execute($certificateParams);

$issuableStatuses = project_issuable_statuses();
$issuableCondition = '1=0';
if ($issuableStatuses !== []) {
    $issuableStatusHolders = implode(',', array_fill(0, count($issuableStatuses), '?'));
    $issuableCondition = "p.status IN ($issuableStatusHolders)";
}
$activeProjects = db()->prepare(
    "SELECT COUNT(*) FROM projects p WHERE $projectScope AND $issuableCondition"
);
$activeProjects->execute([...$projectParams, ...$issuableStatuses]);

$metrics = [
    'last_cert' => $lastCertificate->fetchColumn() ?: '-',
    'today' => (int) $issuedToday->fetchColumn(),
    'pending' => (int) $pendingReview->fetchColumn(),
    'active' => (int) $activeProjects->fetchColumn(),
];

render('admin/dashboard', compact('projects', 'metrics') + ['title' => 'Projects']);
