<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$actor = App\Permissions::require('users.manage');
$id = (int) input('id');
$roles = App\Permissions::roleNames(App\Permissions::isSuperAdmin($actor));
$statuses = ['active', 'disabled'];
$accessModes = ['all', 'selected'];
$permissionKeys = App\Permissions::permissionKeys();

$statement = db()->prepare('SELECT * FROM users WHERE id = :id');
$statement->execute(['id' => $id]);
$editUser = $statement->fetch();
if (!$editUser || !App\Permissions::mayManageTarget($actor, $editUser)) {
    http_response_code(404);
    exit('User not found.');
}

if (request_method('POST')) {
    App\Csrf::verify();
    $pdo = db();

    try {
        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
            $activeSuperAdminCount = (int) $pdo->query(
                "SELECT COUNT(*) FROM users WHERE role = 'super_admin' AND status = 'active'"
            )->fetchColumn();
        } else {
            $pdo->beginTransaction();
            $activeSuperAdmins = $pdo->query(
                "SELECT id FROM users
                 WHERE role = 'super_admin' AND status = 'active'
                 ORDER BY id FOR UPDATE"
            )->fetchAll(PDO::FETCH_COLUMN);
            $activeSuperAdminCount = count($activeSuperAdmins);
        }

        $targetSql = 'SELECT * FROM users WHERE id = :id';
        if (App\Database::driver() === 'mysql') {
            $targetSql .= ' FOR UPDATE';
        }
        $targetStatement = $pdo->prepare($targetSql);
        $targetStatement->execute(['id' => $id]);
        $target = $targetStatement->fetch();
        if (!$target) {
            throw new RuntimeException('User not found.');
        }

        $role = (string) input('role');
        $status = (string) input('status');
        $accessMode = (string) input('project_access_mode');
        $newPassword = (string) input('new_password');
        if (!in_array($role, $roles, true)
            || !in_array($status, $statuses, true)
            || !in_array($accessMode, $accessModes, true)) {
            throw new RuntimeException('Invalid user configuration.');
        }
        if ($newPassword !== '' && strlen($newPassword) < 12) {
            throw new RuntimeException('New password must contain at least 12 characters.');
        }
        if (!App\Permissions::mayManageTarget($actor, $target)
            || !App\Permissions::mayAssignRole($actor, $role)) {
            throw new RuntimeException('Access denied.', 403);
        }

        $overrides = [];
        foreach ($permissionKeys as $key) {
            $mode = $_POST['permission'][$key] ?? 'inherit';
            if (!in_array($mode, ['inherit', 'allow', 'deny'], true)) {
                throw new RuntimeException('Invalid permission override.');
            }
            if ($mode !== 'inherit') {
                if ($mode === 'allow' && !App\Permissions::can($actor, $key)) {
                    throw new RuntimeException('Cannot grant a permission you do not hold.', 403);
                }
                $overrides[$key] = $mode === 'allow';
            }
        }

        $projectIds = array_map('intval', explode(',', (string) input('project_ids')));
        $projectIds = array_values(array_unique(array_filter(
            $projectIds,
            static fn (int $projectId): bool => $projectId > 0
        )));
        sort($projectIds);
        if (!App\Permissions::mayAssignProjectAccess($actor, $accessMode, $projectIds)) {
            throw new RuntimeException('Cannot grant project access outside your own scope.', 403);
        }
        if ($projectIds) {
            $holders = implode(',', array_fill(0, count($projectIds), '?'));
            $projectCheck = $pdo->prepare("SELECT COUNT(*) FROM projects WHERE id IN ($holders)");
            $projectCheck->execute($projectIds);
            if ((int) $projectCheck->fetchColumn() !== count($projectIds)) {
                throw new RuntimeException('One or more Project IDs do not exist.');
            }
        }

        $currentOverrides = json_decode((string) ($target['permission_overrides_json'] ?? '{}'), true) ?: [];
        $currentOverrides = array_intersect_key($currentOverrides, array_flip($permissionKeys));
        ksort($currentOverrides);
        ksort($overrides);

        $currentProjectIds = json_decode((string) ($target['project_ids_json'] ?? '[]'), true) ?: [];
        $currentProjectIds = array_map('intval', $currentProjectIds);
        $currentProjectIds = array_values(array_unique(array_filter(
            $currentProjectIds,
            static fn (int $projectId): bool => $projectId > 0
        )));
        sort($currentProjectIds);

        $roleConfigurationChanged = $role !== $target['role']
            || $accessMode !== $target['project_access_mode']
            || $projectIds !== $currentProjectIds
            || $overrides !== $currentOverrides;
        if ($roleConfigurationChanged && !App\Permissions::can($actor, 'roles.manage')) {
            throw new RuntimeException('Access denied.', 403);
        }

        if (App\Permissions::removesActiveSuperAdmin($target, $role, $status)) {
            if ($activeSuperAdminCount <= 1) {
                throw new RuntimeException('The last active Super Admin cannot be disabled or demoted.');
            }
        }

        $update = $pdo->prepare(
            'UPDATE users
             SET role = :role,
                 permission_overrides_json = :overrides,
                 project_access_mode = :access_mode,
                 project_ids_json = :projects,
                 status = :status,
                 updated_at = CURRENT_TIMESTAMP
             WHERE id = :id'
        );
        $update->execute([
            'role' => $role,
            'overrides' => json_encode($overrides, JSON_UNESCAPED_SLASHES),
            'access_mode' => $accessMode,
            'projects' => json_encode($projectIds),
            'status' => $status,
            'id' => $id,
        ]);

        if ($newPassword !== '') {
            $pdo->prepare(
                'UPDATE users SET password_hash = :hash, updated_at = CURRENT_TIMESTAMP WHERE id = :id'
            )->execute([
                'hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                'id' => $id,
            ]);
        }

        App\Audit::required($pdo, 'update_user_permissions', 'user', $id, [
            'role' => $role,
            'status' => $status,
            'password_changed' => $newPassword !== '',
        ]);
        $pdo->commit();
        flash('success', 'User and permissions saved.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ((int) $exception->getCode() === 403) {
            http_response_code(403);
            exit('Access denied.');
        }
        if (!$exception instanceof RuntimeException) {
            error_log('User update failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to update the user.');
    }

    redirect('admin/user-edit.php?id=' . $id);
}

$overrides = json_decode((string) $editUser['permission_overrides_json'], true) ?: [];
render('admin/user-edit', compact('editUser', 'permissionKeys', 'overrides', 'roles') + ['title' => 'Edit Permissions']);
