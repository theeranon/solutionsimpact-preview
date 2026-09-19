<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$fail = static function (int $status, string $message): never {
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_SLASHES);
    exit;
};

if (!request_method('POST')) {
    $fail(404, 'Not found.');
}
$providedKey = (string) ($_POST['setup_key'] ?? '');
if ($providedKey === '' || !hash_equals((string) config('app.setup_key'), $providedKey)) {
    usleep(250000);
    $fail(404, 'Not found.');
}

$action = (string) ($_POST['action'] ?? '');
$pdo = db();
$readUatMarkers = static function (): array {
    $markers = [
        'project_name' => trim((string) ($_POST['project_name'] ?? '')),
        'template_name' => trim((string) ($_POST['template_name'] ?? '')),
        'api_client_name' => trim((string) ($_POST['api_client_name'] ?? '')),
        'user_email' => mb_strtolower(trim((string) ($_POST['user_email'] ?? ''))),
    ];
    if (!str_starts_with($markers['project_name'], '__UAT_DELETE__')
        || !str_starts_with($markers['template_name'], '__UAT_DELETE__')
        || !str_starts_with($markers['api_client_name'], '__UAT_DELETE__')
        || !str_ends_with($markers['user_email'], '@example.invalid')) {
        throw new RuntimeException('Cleanup markers are invalid.');
    }
    return $markers;
};

try {
    if ($action === 'reset_admin') {
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        $password = (string) ($_POST['password'] ?? '');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 20) {
            throw new RuntimeException('Invalid reset payload.');
        }

        $pdo->beginTransaction();
        $sql = "SELECT id FROM users WHERE email=:email AND role='super_admin' AND status='active'";
        if (App\Database::driver() === 'mysql') {
            $sql .= ' FOR UPDATE';
        }
        $statement = $pdo->prepare($sql);
        $statement->execute(['email' => $email]);
        $ids = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        if (count($ids) !== 1) {
            throw new RuntimeException('Active Super Admin was not found uniquely.');
        }
        $pdo->prepare('UPDATE users SET password_hash=:hash,updated_at=CURRENT_TIMESTAMP WHERE id=:id')->execute([
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => $ids[0],
        ]);
        App\Audit::required($pdo, 'rotate_admin_password', 'user', $ids[0], ['source' => 'one_time_maintenance']);
        $pdo->commit();
        echo json_encode(['ok' => true, 'action' => $action], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'snapshot') {
        $sequence = $pdo->query("SELECT prefix,padding,next_value FROM number_sequences WHERE sequence_key='certificate'")->fetch();
        echo json_encode([
            'ok' => true,
            'action' => $action,
            'sequence' => $sequence,
            'projects' => (int) $pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
            'certificates' => (int) $pdo->query('SELECT COUNT(*) FROM certificates')->fetchColumn(),
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'verify_cleanup') {
        $markers = $readUatMarkers();
        $counts = [];
        foreach ([
            'projects' => ['SELECT COUNT(*) FROM projects WHERE name=:value', $markers['project_name']],
            'participants' => ['SELECT COUNT(*) FROM participants p JOIN projects j ON j.id=p.project_id WHERE j.name=:value', $markers['project_name']],
            'certificates' => ['SELECT COUNT(*) FROM certificates c JOIN projects j ON j.id=c.project_id WHERE j.name=:value', $markers['project_name']],
            'templates' => ['SELECT COUNT(*) FROM templates WHERE name=:value', $markers['template_name']],
            'api_clients' => ['SELECT COUNT(*) FROM api_clients WHERE name=:value', $markers['api_client_name']],
            'api_idempotency' => ['SELECT COUNT(*) FROM api_idempotency i JOIN api_clients a ON a.id=i.api_client_id WHERE a.name=:value', $markers['api_client_name']],
            'users' => ['SELECT COUNT(*) FROM users WHERE email=:value', $markers['user_email']],
        ] as $key => [$sql, $value]) {
            $statement = $pdo->prepare($sql);
            $statement->execute(['value' => $value]);
            $counts[$key] = (int) $statement->fetchColumn();
        }
        echo json_encode([
            'ok' => true,
            'action' => $action,
            'clean' => array_sum($counts) === 0,
            'counts' => $counts,
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    if ($action === 'cleanup_uat') {
        $markers = $readUatMarkers();
        $projectName = $markers['project_name'];
        $templateName = $markers['template_name'];
        $apiClientName = $markers['api_client_name'];
        $userEmail = $markers['user_email'];

        $pdo->beginTransaction();
        $projectSql = 'SELECT id FROM projects WHERE name=:name';
        if (App\Database::driver() === 'mysql') {
            $projectSql .= ' FOR UPDATE';
        }
        $projectStatement = $pdo->prepare($projectSql);
        $projectStatement->execute(['name' => $projectName]);
        $projectIds = array_map('intval', $projectStatement->fetchAll(PDO::FETCH_COLUMN));
        if (count($projectIds) > 1) {
            throw new RuntimeException('UAT project marker is not unique.');
        }

        $projectId = $projectIds[0] ?? 0;
        $certificateIds = [];
        $sequences = [];
        if ($projectId > 0) {
            $certificateStatement = $pdo->prepare('SELECT id,sequence_value FROM certificates WHERE project_id=:project ORDER BY sequence_value');
            $certificateStatement->execute(['project' => $projectId]);
            $certificateRows = $certificateStatement->fetchAll();
            $certificateIds = array_map('intval', array_column($certificateRows, 'id'));
            $sequences = array_map('intval', array_column($certificateRows, 'sequence_value'));
        }

        $sequenceRolledBack = false;
        if ($sequences) {
            $minimum = min($sequences);
            $maximum = max($sequences);
            $contiguous = count($sequences) === ($maximum - $minimum + 1)
                && $sequences === range($minimum, $maximum);
            $otherMaxStatement = $pdo->prepare('SELECT MAX(sequence_value) FROM certificates WHERE project_id<>:project');
            $otherMaxStatement->execute(['project' => $projectId]);
            $otherMax = (int) ($otherMaxStatement->fetchColumn() ?: 0);
            $nextSql = "SELECT next_value FROM number_sequences WHERE sequence_key='certificate'";
            if (App\Database::driver() === 'mysql') {
                $nextSql .= ' FOR UPDATE';
            }
            $currentNext = (int) $pdo->query($nextSql)->fetchColumn();
            if ($contiguous && $otherMax < $minimum && $currentNext === $maximum + 1) {
                $pdo->prepare("UPDATE number_sequences SET next_value=:next,updated_at=CURRENT_TIMESTAMP WHERE sequence_key='certificate'")
                    ->execute(['next' => $minimum]);
                $sequenceRolledBack = true;
            }
        }

        if ($projectId > 0) {
            $pdo->prepare('DELETE FROM certificates WHERE project_id=:project')->execute(['project' => $projectId]);
            $pdo->prepare('DELETE FROM participants WHERE project_id=:project')->execute(['project' => $projectId]);
            $pdo->prepare('DELETE FROM projects WHERE id=:project')->execute(['project' => $projectId]);
        }

        $templateStatement = $pdo->prepare('SELECT id,background_path FROM templates WHERE name=:name');
        $templateStatement->execute(['name' => $templateName]);
        $templateRows = $templateStatement->fetchAll();
        $templateIds = array_map('intval', array_column($templateRows, 'id'));
        if ($templateIds) {
            $holders = implode(',', array_fill(0, count($templateIds), '?'));
            $referenceStatement = $pdo->prepare("SELECT COUNT(*) FROM certificates WHERE template_id IN ($holders)");
            $referenceStatement->execute($templateIds);
            if ((int) $referenceStatement->fetchColumn() > 0) {
                throw new RuntimeException('UAT template still has certificate references.');
            }
            $pdo->prepare("DELETE FROM templates WHERE id IN ($holders)")->execute($templateIds);
        }

        $clientLookup = $pdo->prepare('SELECT id FROM api_clients WHERE name=:name');
        $clientLookup->execute(['name' => $apiClientName]);
        $clientIds = array_map('intval', $clientLookup->fetchAll(PDO::FETCH_COLUMN));
        if ($clientIds) {
            $clientHolders = implode(',', array_fill(0, count($clientIds), '?'));
            $pdo->prepare("DELETE FROM api_idempotency WHERE api_client_id IN ($clientHolders)")->execute($clientIds);
            $clientStatement = $pdo->prepare("DELETE FROM api_clients WHERE id IN ($clientHolders)");
            $clientStatement->execute($clientIds);
            $deletedClients = $clientStatement->rowCount();
        } else {
            $deletedClients = 0;
        }
        $userStatement = $pdo->prepare("DELETE FROM users WHERE email=:email AND role<>'super_admin'");
        $userStatement->execute(['email' => $userEmail]);
        $deletedUsers = $userStatement->rowCount();

        App\Audit::required($pdo, 'production_uat_cleanup', 'project', $projectId ?: null, [
            'project_name' => $projectName,
            'certificate_count' => count($certificateIds),
            'sequence_rolled_back' => $sequenceRolledBack,
        ]);
        $pdo->commit();

        $uploadDirectory = rtrim((string) config('uploads.directory'), '/');
        foreach (array_unique(array_filter(array_column($templateRows, 'background_path'))) as $backgroundPath) {
            $file = $uploadDirectory . '/' . basename((string) $backgroundPath);
            if (is_file($file)) {
                @unlink($file);
            }
        }

        echo json_encode([
            'ok' => true,
            'action' => $action,
            'deleted_project' => $projectId > 0,
            'deleted_certificates' => count($certificateIds),
            'deleted_templates' => count($templateIds),
            'deleted_api_clients' => $deletedClients,
            'deleted_users' => $deletedUsers,
            'sequence_rolled_back' => $sequenceRolledBack,
        ], JSON_UNESCAPED_SLASHES);
        exit;
    }

    throw new RuntimeException('Unknown maintenance action.');
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('One-time maintenance failed: ' . $exception->getMessage());
    $fail(500, 'Maintenance operation failed.');
}
