<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$actor = App\Permissions::require('users.manage');
$roles = App\Permissions::roleNames();
$defaultRole = App\Permissions::leastPrivilegedRole();
$createRoles = App\Permissions::can($actor, 'roles.manage')
    ? App\Permissions::roleNames(false)
    : [$defaultRole];
if (App\Permissions::isSuperAdmin($actor)) {
    array_unshift($createRoles, 'super_admin');
}

if (request_method('POST')) {
    App\Csrf::verify();
    $pdo = db();
    try {
        $email = mb_strtolower(trim((string) input('email')));
        $fullName = trim((string) input('full_name'));
        $password = (string) input('password');
        $role = (string) input('role', $defaultRole);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190 || $fullName === '' || mb_strlen($fullName) > 190 || strlen($password) < 12) {
            throw new RuntimeException('Full name, valid email, and a 12-character password are required.');
        }
        if (!in_array($role, $roles, true)) {
            throw new RuntimeException('Invalid role.');
        }
        if (!App\Permissions::mayAssignRole($actor, $role)) {
            http_response_code(403);
            exit('Access denied.');
        }
        if ($role !== $defaultRole && !App\Permissions::can($actor, 'roles.manage')) {
            http_response_code(403);
            exit('Access denied.');
        }

        $actorProjectIds = App\Permissions::allowedProjectIds($actor);
        $accessMode = $actorProjectIds === null ? 'all' : 'selected';
        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
        }
        $statement = $pdo->prepare(
            'INSERT INTO users
             (email, full_name, password_hash, role, project_access_mode, project_ids_json, status, created_at, updated_at)
             VALUES (:email, :name, :hash, :role, :access, :projects, :status, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)'
        );
        $statement->execute([
            'email' => $email,
            'name' => $fullName,
            'hash' => password_hash($password, PASSWORD_DEFAULT),
            'role' => $role,
            'access' => $accessMode,
            'projects' => json_encode($actorProjectIds ?? []),
            'status' => 'active',
        ]);
        $newUserId = (int) $pdo->lastInsertId();
        App\Audit::required($pdo, 'create_user', 'user', $newUserId, ['role' => $role]);
        $pdo->commit();
        flash('success', 'User created.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$exception instanceof RuntimeException) {
            error_log('User creation failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to create the user.');
    }
    redirect('admin/users.php');
}

$users = db()->query(
    'SELECT id, email, full_name, role, project_access_mode,
            project_ids_json, status, last_login_at, created_at, updated_at
     FROM users ORDER BY id'
)->fetchAll();
$users = array_values(array_filter(
    $users,
    static fn (array $target): bool => App\Permissions::mayManageTarget($actor, $target)
));

render('admin/users', compact('users', 'createRoles') + ['title' => 'Users & Permissions']);
