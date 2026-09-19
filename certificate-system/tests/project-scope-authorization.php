<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/Permissions.php';

use App\Permissions;

$failures = [];
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if (!$condition) {
        $failures[] = $message;
    }
};

$selectedAdmin = [
    'id' => 10,
    'role' => 'admin',
    'permission_overrides_json' => '{}',
    'project_access_mode' => 'selected',
    'project_ids_json' => '[2,5]',
];
$allAdmin = $selectedAdmin;
$allAdmin['project_access_mode'] = 'all';
$allAdmin['project_ids_json'] = '[]';
$superAdmin = $allAdmin;
$superAdmin['role'] = 'super_admin';

$insideUser = ['role' => 'viewer', 'project_access_mode' => 'selected', 'project_ids_json' => '[2]'];
$insideBothUser = ['role' => 'viewer', 'project_access_mode' => 'selected', 'project_ids_json' => '[2,5]'];
$overlapUser = ['role' => 'viewer', 'project_access_mode' => 'selected', 'project_ids_json' => '[2,3]'];
$outsideUser = ['role' => 'viewer', 'project_access_mode' => 'selected', 'project_ids_json' => '[3]'];
$globalUser = ['role' => 'viewer', 'project_access_mode' => 'all', 'project_ids_json' => '[]'];

$assert(Permissions::mayManageTarget($selectedAdmin, $insideUser), 'selected Admin should manage an in-scope user');
$assert(Permissions::mayManageTarget($selectedAdmin, $insideBothUser), 'selected Admin should manage a user fully inside its scope');
$assert(!Permissions::mayManageTarget($selectedAdmin, $overlapUser), 'selected Admin must not manage a user spanning an unrelated Project');
$assert(!Permissions::mayManageTarget($selectedAdmin, $outsideUser), 'selected Admin must not manage an unrelated user');
$assert(!Permissions::mayManageTarget($selectedAdmin, $globalUser), 'selected Admin must not manage a global user');
$assert(Permissions::mayManageTarget($superAdmin, $globalUser), 'Super Admin should retain global user access');

$assert(Permissions::mayAssignProjectAccess($selectedAdmin, 'selected', [2]), 'selected Admin should assign an in-scope Project');
$assert(!Permissions::mayAssignProjectAccess($selectedAdmin, 'selected', [2, 3]), 'selected Admin must not assign an unrelated Project');
$assert(!Permissions::mayAssignProjectAccess($selectedAdmin, 'all', []), 'selected Admin must not grant all-Project access');
$assert(Permissions::mayAssignProjectAccess($superAdmin, 'all', []), 'Super Admin should grant all-Project access');

$insideClient = ['project_ids_json' => '[2]'];
$insideBothClient = ['project_ids_json' => '[2,5]'];
$overlapClient = ['project_ids_json' => '[2,3]'];
$outsideClient = ['project_ids_json' => '[3]'];
$globalClient = ['project_ids_json' => '[]'];
$legacyGlobalClient = ['project_ids_json' => null];
$malformedClient = ['project_ids_json' => '{bad-json'];
$zeroIdClient = ['project_ids_json' => '[0]'];
$objectScopeClient = ['project_ids_json' => '{"project":2}'];

$assert(Permissions::mayAccessApiClient($selectedAdmin, $insideClient), 'selected Admin should access an in-scope API client');
$assert(Permissions::mayAccessApiClient($selectedAdmin, $insideBothClient), 'selected Admin should access a client fully inside its scope');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $overlapClient), 'selected Admin must not access a client spanning an unrelated Project');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $outsideClient), 'selected Admin must not access an unrelated API client');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $globalClient), 'selected Admin must not access a global API client');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $legacyGlobalClient), 'selected Admin must not access a legacy global API client');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $malformedClient), 'selected Admin must fail closed on malformed API client scope');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $zeroIdClient), 'selected Admin must fail closed on a non-positive API client Project ID');
$assert(!Permissions::mayAccessApiClient($selectedAdmin, $objectScopeClient), 'selected Admin must fail closed on an object-shaped API client scope');
$assert(Permissions::mayAccessApiClient($superAdmin, $globalClient), 'Super Admin should retain global API client access');

$assert(Permissions::mayViewAuditObject($selectedAdmin, 'project', 2), 'selected Admin should view an in-scope Project audit object');
$assert(!Permissions::mayViewAuditObject($selectedAdmin, 'project', 3), 'selected Admin must not view an unrelated Project audit object');
$assert(Permissions::mayViewAuditObject($selectedAdmin, 'user', 20, $insideUser), 'selected Admin should view an in-scope user audit object');
$assert(!Permissions::mayViewAuditObject($selectedAdmin, 'user', 21, $globalUser), 'selected Admin must not view a global user audit object');
$assert(Permissions::mayViewAuditObject($selectedAdmin, 'api_client', 30, $insideClient), 'selected Admin should view an in-scope API client audit object');
$assert(!Permissions::mayViewAuditObject($selectedAdmin, 'api_client', 31, $overlapClient), 'selected Admin must not view a cross-scope API client audit object');
$assert(!Permissions::mayViewAuditObject($selectedAdmin, 'template', 1), 'selected Admin must not view a global audit object');
$assert(!Permissions::mayViewAuditActor($selectedAdmin, 'user', $globalUser), 'selected Admin must not identify a global audit actor');
$assert(!Permissions::mayViewAuditActor($selectedAdmin, 'api_client', $overlapClient), 'selected Admin must not identify a cross-scope API actor');
$assert(Permissions::mayViewAuditActor($selectedAdmin, 'public'), 'public audit actor should not leak a protected identity');
$assert(Permissions::mayViewAuditObject($superAdmin, 'template', 1), 'Super Admin should retain all audit access');

[$scopedSql, $scopedParams] = Permissions::apiClientProjectScope($insideClient, 'c.project_id');
$assert($scopedSql === 'c.project_id IN (?)' && $scopedParams === [2], 'API verify scope SQL should constrain the client Project');
$assert(Permissions::apiClientProjectScope($globalClient, 'c.project_id') === ['1=1', []], 'global API client should retain all-Project verification');
$assert(Permissions::apiClientProjectScope($malformedClient, 'c.project_id') === ['1=0', []], 'malformed API client scope must deny every Project');
$assert(Permissions::apiClientProjectScope($zeroIdClient, 'c.project_id') === ['1=0', []], 'non-positive API client scope must deny every Project');
$assert(Permissions::apiClientProjectScope($objectScopeClient, 'c.project_id') === ['1=0', []], 'object-shaped API client scope must deny every Project');

if (extension_loaded('pdo_sqlite')) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('CREATE TABLE certificates (cert_no TEXT, project_id INTEGER, status TEXT)');
    $pdo->exec("INSERT INTO certificates VALUES ('CERT-P2',2,'issued'),('CERT-P3',3,'issued')");
    $verify = $pdo->prepare(
        "SELECT cert_no FROM certificates c
         WHERE cert_no = ? AND status = 'issued' AND {$scopedSql}"
    );
    $verify->execute(['CERT-P2', ...$scopedParams]);
    $assert($verify->fetchColumn() === 'CERT-P2', 'API verify should return an in-scope certificate');
    $verify->execute(['CERT-P3', ...$scopedParams]);
    $assert($verify->fetchColumn() === false, 'API verify must hide an unrelated certificate');
}

$routeRequirements = [
    'admin/users.php' => 'Permissions::mayManageTarget',
    'admin/user-edit.php' => 'Permissions::mayAssignProjectAccess',
    'admin/api-clients.php' => 'Permissions::mayAccessApiClient',
    'admin/audit-logs.php' => 'Permissions::mayViewAuditObject',
    'api/certificates/verify.php' => 'Permissions::apiClientProjectScope',
];
foreach ($routeRequirements as $relativePath => $needle) {
    $source = (string) file_get_contents(dirname(__DIR__) . '/' . $relativePath);
    $assert(str_contains($source, $needle), "{$relativePath} is missing server-side scope enforcement");
}

if ($failures !== []) {
    foreach ($failures as $failure) {
        fwrite(STDERR, "FAIL: {$failure}\n");
    }
    exit(1);
}

fwrite(STDOUT, "Project-scoped authorization regression tests passed.\n");
