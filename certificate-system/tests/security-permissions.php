<?php
declare(strict_types=1);

$GLOBALS['permission_test_settings'] = [];
function setting(string $key, mixed $default = null): mixed
{
    return $GLOBALS['permission_test_settings'][$key] ?? $default;
}

require dirname(__DIR__) . '/app/Permissions.php';

use App\Permissions;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$admin = [
    'role' => 'admin',
    'permission_overrides_json' => '{}',
    'project_access_mode' => 'all',
    'project_ids_json' => '[]',
];
$viewer = [
    'role' => 'viewer',
    'permission_overrides_json' => '{}',
    'project_access_mode' => 'selected',
    'project_ids_json' => '[2,5,5,0,-1]',
];
$superAdmin = $admin;
$superAdmin['role'] = 'super_admin';

foreach (['settings.view', 'settings.manage', 'users.manage', 'roles.manage', 'api.manage', 'audit.view'] as $permission) {
    $assert(Permissions::can($admin, $permission), "admin should receive {$permission}");
}
$assert(!Permissions::can($viewer, 'settings.manage'), 'viewer must not manage settings');
$assert(Permissions::can($viewer, 'projects.view', 2), 'selected-project viewer should access project 2');
$assert(!Permissions::can($viewer, 'projects.view', 3), 'selected-project viewer must not access project 3');
$assert(Permissions::allowedProjectIds($viewer) === [2, 5], 'project IDs should be normalized and deduplicated');
$assert(Permissions::allowedProjectIds($admin) === null, 'all-project access should return null scope');

$GLOBALS['permission_test_settings']['role_permissions'] = [
    'project_operator' => ['projects.view', 'certificates.view'],
    'auditor' => ['audit.view'],
];
$customOperator = $viewer;
$customOperator['role'] = 'project_operator';
$assert(Permissions::roleNames(false) === ['project_operator', 'auditor'], 'configured role names should replace defaults');
$assert(Permissions::can($customOperator, 'certificates.view', 2), 'configured role permission should be enforced');
$assert(!Permissions::can($customOperator, 'templates.view', 2), 'removed default permission must not remain active');
$assert(Permissions::mayAssignRole($admin, 'auditor'), 'configured custom role should be assignable');
$assert(!Permissions::mayAssignRole($admin, 'unknown_role'), 'unknown role must not be assignable');
$GLOBALS['permission_test_settings'] = [];

[$selectedSql, $selectedParams] = Permissions::projectScope($viewer, 'c.project_id');
$assert($selectedSql === 'c.project_id IN (?,?)' && $selectedParams === [2, 5], 'selected scope SQL is incorrect');
$emptyScopeUser = $viewer;
$emptyScopeUser['project_ids_json'] = '[]';
$assert(Permissions::projectScope($emptyScopeUser, 'p.id') === ['1=0', []], 'empty project scope must deny every row');

$assert(
    Permissions::permissionForRequest('settings.view', '/admin/settings.php', 'POST') === 'settings.manage',
    'settings POST must require settings.manage'
);
$assert(
    Permissions::permissionForRequest('settings.view', '/admin/api-clients.php', 'POST') === 'api.manage',
    'API client POST must require api.manage'
);
$assert(
    Permissions::permissionForRequest('settings.view', '/admin/audit-logs.php', 'GET') === 'audit.view',
    'audit log route must require audit.view'
);
$assert(
    Permissions::permissionForRequest('settings.view', '/admin/settings.php', 'GET') === 'settings.view',
    'settings GET must remain settings.view'
);

$targetSuperAdmin = ['role' => 'super_admin', 'status' => 'active'];
$assert(!Permissions::mayAssignRole($admin, 'super_admin'), 'non-Super Admin must not assign super_admin');
$assert(Permissions::mayAssignRole($superAdmin, 'super_admin'), 'Super Admin should assign super_admin');
$assert(!Permissions::mayManageTarget($admin, $targetSuperAdmin), 'non-Super Admin must not modify a Super Admin');
$assert(Permissions::mayManageTarget($superAdmin, $targetSuperAdmin), 'Super Admin should modify another Super Admin');
$limitedAdmin = $admin;
$limitedAdmin['project_access_mode'] = 'selected';
$limitedAdmin['project_ids_json'] = '[2,5]';
$subsetTarget = ['role' => 'viewer', 'project_access_mode' => 'selected', 'project_ids_json' => '[2]'];
$allProjectTarget = ['role' => 'viewer', 'project_access_mode' => 'all', 'project_ids_json' => '[]'];
$outsideTarget = ['role' => 'viewer', 'project_access_mode' => 'selected', 'project_ids_json' => '[3]'];
$assert(Permissions::mayManageTarget($limitedAdmin, $subsetTarget), 'limited Admin should manage a user inside its project scope');
$assert(!Permissions::mayManageTarget($limitedAdmin, $allProjectTarget), 'limited Admin must not manage an all-project user');
$assert(!Permissions::mayManageTarget($limitedAdmin, $outsideTarget), 'limited Admin must not manage a user outside its project scope');
$assert(!Permissions::mayAssignProjectAccess($limitedAdmin, 'all', []), 'limited Admin must not grant all-project access');
$assert(Permissions::mayAssignProjectAccess($limitedAdmin, 'selected', [2]), 'limited Admin should grant a Project inside its scope');
$assert(!Permissions::mayAssignProjectAccess($limitedAdmin, 'selected', [2, 3]), 'limited Admin must not grant an outside Project');
$assert(
    Permissions::removesActiveSuperAdmin($targetSuperAdmin, 'admin', 'active'),
    'demoting an active Super Admin must trigger last-admin protection'
);
$assert(
    Permissions::removesActiveSuperAdmin($targetSuperAdmin, 'super_admin', 'disabled'),
    'disabling an active Super Admin must trigger last-admin protection'
);
$assert(
    !Permissions::removesActiveSuperAdmin($targetSuperAdmin, 'super_admin', 'active'),
    'unchanged active Super Admin must not trigger last-admin protection'
);

$sourceRequirements = [
    'admin/dashboard.php' => 'Permissions::projectScope',
    'admin/certificates.php' => 'Permissions::projectScope',
    'admin/import.php' => "Permissions::require('certificates.import'",
    'admin/users.php' => "Permissions::require('users.manage'",
    'admin/user-edit.php' => 'Permissions::mayAssignProjectAccess',
    'admin/api-clients.php' => 'Permissions::mayAccessApiClient',
    'admin/audit-logs.php' => 'Permissions::mayViewAuditObject',
    'app/ApiAuth.php' => 'Permissions::allowedApiClientProjectIds',
    'api/certificates/verify.php' => 'Permissions::apiClientProjectScope',
];
foreach ($sourceRequirements as $relativePath => $needle) {
    $source = (string) file_get_contents(dirname(__DIR__) . '/' . $relativePath);
    $assert(str_contains($source, $needle), "{$relativePath} is missing security gate {$needle}");
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Security permission tests passed.\n");
