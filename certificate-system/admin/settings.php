<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';

$user = App\Permissions::require(request_method('POST') ? 'settings.manage' : 'settings.view');

if (request_method('POST')) {
    App\Csrf::verify();
    $pdo = db();
    try {
        $prefix = strtoupper(trim((string) input('prefix')));
        if (!preg_match('/^[A-Z0-9_-]{1,20}$/', $prefix)) {
            throw new RuntimeException('Prefix must contain 1-20 letters, numbers, underscores, or hyphens.');
        }
        $padding = (int) input('padding');
        $next = (int) input('next_value');
        if ($padding < 1 || $padding > 12 || $next < 1) {
            throw new RuntimeException('Certificate numbering values are invalid.');
        }

        $list = static function (string $key, int $itemLength, string $pattern = '/^.{1,}$/u'): string {
            $items = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) input($key))))));
            if (!$items || count($items) > 50) {
                throw new RuntimeException($key . ' must contain 1-50 values.');
            }
            foreach ($items as $item) {
                if (mb_strlen($item) > $itemLength || !preg_match($pattern, $item)) {
                    throw new RuntimeException($key . ' contains an invalid value.');
                }
            }
            return implode(', ', $items);
        };

        $issuerName = trim((string) input('issuer_name'));
        if ($issuerName === '' || mb_strlen($issuerName) > 190) {
            throw new RuntimeException('Issuer name is required and must not exceed 190 characters.');
        }
        $printMargin = (string) input('print_margin', 'none');
        $printPackLimit = (int) input('print_pack_limit', 100);
        $apiMode = (string) input('api_default_mode', 'issue_pending_review');
        $apiRateLimit = (int) input('api_rate_limit', 120);
        if (!in_array($printMargin, ['none', 'default'], true)) {
            throw new RuntimeException('Print margin is invalid.');
        }
        if ($printPackLimit < 1 || $printPackLimit > 500) {
            throw new RuntimeException('Print pack limit must be between 1 and 500 certificates.');
        }
        if (!in_array($apiMode, ['reserve_only', 'issue_immediate', 'issue_pending_review'], true)) {
            throw new RuntimeException('Default API issue mode is invalid.');
        }
        if ($apiRateLimit < 1 || $apiRateLimit > 10000) {
            throw new RuntimeException('API rate limit must be between 1 and 10,000.');
        }

        $projectStatuses = $list('project_statuses', 30, '/^[a-z][a-z0-9_]{0,29}$/');
        $projectStatusValues = array_map('trim', explode(',', $projectStatuses));
        $editableProjectStatuses = $list('project_editable_statuses', 30, '/^[a-z][a-z0-9_]{0,29}$/');
        $issuableProjectStatuses = $list('project_issuable_statuses', 30, '/^[a-z][a-z0-9_]{0,29}$/');
        foreach (array_merge(
            array_map('trim', explode(',', $editableProjectStatuses)),
            array_map('trim', explode(',', $issuableProjectStatuses))
        ) as $status) {
            if (!in_array($status, $projectStatusValues, true)) {
                throw new RuntimeException('Project action statuses must exist in Project statuses.');
            }
        }

        $importMapping = $list('import_mapping', 64, '/^[a-z][a-z0-9_]{0,63}$/');
        if (!in_array('full_name', array_map('trim', explode(',', $importMapping)), true)) {
            throw new RuntimeException('Import mapping must include full_name.');
        }

        $allowedPublicFields = ['full_name', 'course_name', 'issue_date', 'certificate_type', 'project', 'instructor_name'];
        $publicFields = array_values(array_unique(array_intersect((array) ($_POST['public_fields'] ?? []), $allowedPublicFields)));

        $roleDefinitions = App\Permissions::roleDefinitions();
        if (App\Permissions::can($user, 'roles.manage')) {
            $postedRoles = $_POST['role_definitions'] ?? null;
            if (!is_array($postedRoles) || count($postedRoles) < 1 || count($postedRoles) > 12) {
                throw new RuntimeException('Role templates must contain between 1 and 12 roles.');
            }
            $roleDefinitions = [];
            $permissionKeys = App\Permissions::permissionKeys();
            foreach ($postedRoles as $postedRole) {
                if (!is_array($postedRole)) {
                    throw new RuntimeException('Role template payload is invalid.');
                }
                $role = strtolower(trim((string) ($postedRole['name'] ?? '')));
                if ($role === 'super_admin' || !preg_match('/^[a-z][a-z0-9_]{1,29}$/', $role)) {
                    throw new RuntimeException('Role names must use 2-30 lowercase letters, numbers, or underscores.');
                }
                if (array_key_exists($role, $roleDefinitions)) {
                    throw new RuntimeException('Role names must be unique.');
                }
                $permissions = $postedRole['permissions'] ?? [];
                if (!is_array($permissions) || array_diff($permissions, $permissionKeys) !== []) {
                    throw new RuntimeException('Role permissions contain an invalid value.');
                }
                $permissions = array_values(array_unique($permissions));
                foreach ($permissions as $permission) {
                    if (!App\Permissions::can($user, (string) $permission)) {
                        throw new RuntimeException('Cannot grant a permission you do not hold.', 403);
                    }
                }
                sort($permissions);
                $roleDefinitions[$role] = $permissions;
            }
        }

        $values = [
            'issuer_name' => $issuerName,
            'certificate_types' => $list('certificate_types', 80),
            'project_statuses' => $projectStatuses,
            'project_editable_statuses' => $editableProjectStatuses,
            'project_issuable_statuses' => $issuableProjectStatuses,
            'template_field_types' => $list('template_field_types', 64, '/^[a-z][a-z0-9_]{0,63}$/'),
            'public_fields' => json_encode($publicFields),
            'role_permissions' => json_encode($roleDefinitions, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            'print_margin' => $printMargin,
            'print_pack_limit' => (string) $printPackLimit,
            'api_default_mode' => $apiMode,
            'api_rate_limit' => (string) $apiRateLimit,
            'import_mapping' => $importMapping,
        ];

        if (App\Database::driver() === 'sqlite') {
            $pdo->exec('BEGIN IMMEDIATE TRANSACTION');
        } else {
            $pdo->beginTransaction();
            $pdo->query("SELECT sequence_key FROM number_sequences WHERE sequence_key = 'certificate' FOR UPDATE")->fetchColumn();
        }
        $maxSequence = (int) ($pdo->query('SELECT MAX(sequence_value) FROM certificates')->fetchColumn() ?: 0);
        if ($next <= $maxSequence) {
            throw new RuntimeException('Next number must be greater than every existing certificate number.');
        }
        $pdo->prepare('UPDATE number_sequences SET prefix=:prefix,padding=:padding,next_value=:next,updated_at=CURRENT_TIMESTAMP WHERE sequence_key=:key')->execute([
            'prefix' => $prefix,
            'padding' => $padding,
            'next' => $next,
            'key' => 'certificate',
        ]);

        $upsert = App\Database::driver() === 'mysql'
            ? 'INSERT INTO settings (setting_key,setting_value,value_type,updated_by,updated_at) VALUES (:key,:value,:type,:user,CURRENT_TIMESTAMP) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),value_type=VALUES(value_type),updated_by=VALUES(updated_by),updated_at=CURRENT_TIMESTAMP'
            : 'INSERT INTO settings (setting_key,setting_value,value_type,updated_by,updated_at) VALUES (:key,:value,:type,:user,CURRENT_TIMESTAMP) ON CONFLICT(setting_key) DO UPDATE SET setting_value=excluded.setting_value,value_type=excluded.value_type,updated_by=excluded.updated_by,updated_at=CURRENT_TIMESTAMP';
        $save = $pdo->prepare($upsert);
        foreach ($values as $key => $value) {
            $save->execute([
                'key' => $key,
                'value' => $value,
                'type' => in_array($key, ['public_fields', 'role_permissions'], true) ? 'json' : 'string',
                'user' => $user['id'],
            ]);
        }
        $roleSql = "SELECT role FROM users WHERE role <> 'super_admin'";
        if (App\Database::driver() === 'mysql') {
            $roleSql .= ' FOR UPDATE';
        }
        $assignedRoles = array_values(array_unique(array_map('strval', $pdo->query($roleSql)->fetchAll(PDO::FETCH_COLUMN))));
        $removedAssignedRoles = array_diff($assignedRoles, array_keys($roleDefinitions));
        if ($removedAssignedRoles !== []) {
            throw new RuntimeException('Cannot remove assigned role: ' . implode(', ', $removedAssignedRoles) . '.');
        }
        App\Audit::required($pdo, 'update_settings', 'settings', null, ['keys' => array_keys($values)]);
        $pdo->commit();
        flash('success', 'Settings saved.');
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (!$exception instanceof RuntimeException) {
            error_log('Settings update failed: ' . $exception->getMessage());
        }
        flash('error', $exception instanceof RuntimeException ? $exception->getMessage() : 'Unable to save settings.');
    }
    redirect('admin/settings.php');
}

$sequence = db()->query("SELECT * FROM number_sequences WHERE sequence_key='certificate'")->fetch();
$rows = db()->query('SELECT setting_key,setting_value FROM settings')->fetchAll();
$settings = [];
foreach ($rows as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
$publicFields = json_decode($settings['public_fields'] ?? '[]', true) ?: [];
$roleDefinitions = App\Permissions::roleDefinitions();
$permissionKeys = App\Permissions::permissionKeys();
$canManageRoles = App\Permissions::can($user, 'roles.manage');
render('admin/settings', compact('sequence', 'settings', 'publicFields', 'roleDefinitions', 'permissionKeys', 'canManageRoles') + ['title' => 'Settings']);
