<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require('api.view');
$allowedModes = ['reserve_only', 'issue_immediate', 'issue_pending_review'];
$allowedScopes = ['verify', 'reserve', 'issue', 'batch_issue'];

if (request_method('POST')) {
    App\Csrf::verify();
    $actor = App\Permissions::require('api.manage');
    $pdo = db();
    try {
        if ((string) input('action') === 'disable') {
            $id = (int) input('client_id');
            if ($id < 1) {
                throw new RuntimeException('API client is invalid.');
            }

            if (App\Database::driver() === 'sqlite') {
                $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            } else {
                $pdo->beginTransaction();
            }
            $clientSql = 'SELECT id, project_ids_json, status FROM api_clients WHERE id = :id';
            if (App\Database::driver() === 'mysql') {
                $clientSql .= ' FOR UPDATE';
            }
            $clientStatement = $pdo->prepare($clientSql);
            $clientStatement->execute(['id' => $id]);
            $targetClient = $clientStatement->fetch();
            if (!$targetClient || !App\Permissions::mayAccessApiClient($actor, $targetClient)) {
                throw new RuntimeException('Access denied.', 403);
            }

            $statement = $pdo->prepare("UPDATE api_clients SET status = 'disabled' WHERE id = :id AND status = 'active'");
            $statement->execute(['id' => $id]);
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('API client is already disabled.');
            }
            App\Audit::required($pdo, 'disable_api_client', 'api_client', $id);
            $pdo->commit();
            flash('success', 'API client disabled.');
            redirect('admin/api-clients.php');
        }

        $name = trim((string) input('name'));
        $mode = (string) input('issue_mode', setting('api_default_mode', 'issue_pending_review'));
        $rateLimit = (int) input('rate_limit', setting('api_rate_limit', 120));
        $scopes = array_values(array_unique(array_intersect((array) ($_POST['scopes'] ?? []), $allowedScopes)));
        if ($name === '' || mb_strlen($name) > 190) {
            throw new RuntimeException('Client name is required and must not exceed 190 characters.');
        }
        if (!in_array($mode, $allowedModes, true)) {
            throw new RuntimeException('Issue mode is invalid.');
        }
        if ($rateLimit < 1 || $rateLimit > 10000) {
            throw new RuntimeException('Rate limit must be between 1 and 10,000 requests per minute.');
        }
        if (!$scopes) {
            throw new RuntimeException('Select at least one API scope.');
        }

        $projectIds = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) input('project_ids'))), static fn(int $id): bool => $id > 0)));
        sort($projectIds);
        $actorProjectIds = App\Permissions::allowedProjectIds($actor);
        if ($actorProjectIds !== null) {
            if ($actorProjectIds === []) {
                throw new RuntimeException('No Project is available for this API client.', 403);
            }
            if (!$projectIds) {
                $projectIds = $actorProjectIds;
            } elseif (array_diff($projectIds, $actorProjectIds) !== []) {
                throw new RuntimeException('Cannot grant API access outside your own Project scope.');
            }
        }
        if ($projectIds) {
            $holders = implode(',', array_fill(0, count($projectIds), '?'));
            $statement = $pdo->prepare("SELECT COUNT(*) FROM projects WHERE id IN ($holders)");
            $statement->execute($projectIds);
            if ((int) $statement->fetchColumn() !== count($projectIds)) {
                throw new RuntimeException('One or more allowed Project IDs do not exist.');
            }
        }

        $plain = 'sic_' . bin2hex(random_bytes(24));
        $prefix = substr($plain, 0, 12);
        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
        }
        $statement = $pdo->prepare('INSERT INTO api_clients (name,key_prefix,key_hash,scopes_json,issue_mode,project_ids_json,rate_limit_per_minute,status,created_by,created_at) VALUES (:name,:prefix,:hash,:scopes,:mode,:projects,:rate_limit,:status,:user,CURRENT_TIMESTAMP)');
        $statement->execute([
            'name' => $name,
            'prefix' => $prefix,
            'hash' => password_hash($plain, PASSWORD_DEFAULT),
            'scopes' => json_encode($scopes),
            'mode' => $mode,
            'projects' => json_encode($projectIds),
            'rate_limit' => $rateLimit,
            'status' => 'active',
            'user' => $actor['id'],
        ]);
        App\Audit::required($pdo, 'create_api_client', 'api_client', (int) $pdo->lastInsertId(), ['prefix' => $prefix]);
        $pdo->commit();
        flash('success', 'API key (shown once): ' . $plain);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((int) $exception->getCode() === 403) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!$exception instanceof RuntimeException) {
            error_log('API client update failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to update API clients.');
    }
    redirect('admin/api-clients.php');
}

$clients = db()->query(
    'SELECT id, name, key_prefix, scopes_json, issue_mode, project_ids_json,
            rate_limit_per_minute, status, created_by, created_at, last_used_at
     FROM api_clients ORDER BY id DESC'
)->fetchAll();
$clients = array_values(array_filter(
    $clients,
    static fn (array $client): bool => App\Permissions::mayAccessApiClient($user, $client)
));
$apiDefaultMode = (string) setting('api_default_mode', 'issue_pending_review');
$apiRateLimit = (int) setting('api_rate_limit', 120);
render('admin/api-clients', compact('clients', 'apiDefaultMode', 'apiRateLimit') + ['title' => 'API Clients']);
