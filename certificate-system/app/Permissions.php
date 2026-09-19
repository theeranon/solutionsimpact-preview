<?php
declare(strict_types=1);

namespace App;

use InvalidArgumentException;

final class Permissions
{
    private const DEFAULT_ROLE_PERMISSIONS = [
        'admin' => [
            'projects.view',
            'projects.manage',
            'certificates.view',
            'certificates.issue',
            'certificates.import',
            'certificates.void',
            'certificates.print',
            'templates.view',
            'templates.manage',
            'api.view',
            'api.manage',
            'settings.view',
            'settings.manage',
            'users.manage',
            'roles.manage',
            'audit.view',
        ],
        'issuer' => [
            'projects.view',
            'certificates.view',
            'certificates.issue',
            'certificates.import',
            'certificates.print',
            'templates.view',
        ],
        'designer' => ['templates.view', 'templates.manage'],
        'viewer' => ['projects.view', 'certificates.view', 'templates.view'],
    ];

    private const PERMISSION_KEYS = [
        'projects.view',
        'projects.manage',
        'certificates.view',
        'certificates.issue',
        'certificates.import',
        'certificates.void',
        'certificates.print',
        'templates.view',
        'templates.manage',
        'api.view',
        'api.manage',
        'settings.view',
        'settings.manage',
        'users.manage',
        'roles.manage',
        'audit.view',
    ];

    public static function can(array $user, string $permission, ?int $projectId = null): bool
    {
        if (self::isSuperAdmin($user)) {
            return true;
        }

        $overrides = json_decode((string) ($user['permission_overrides_json'] ?? '{}'), true) ?: [];
        if (array_key_exists($permission, $overrides)) {
            return (bool) $overrides[$permission] && self::projectAllowed($user, $projectId);
        }

        return in_array($permission, self::roleDefinitions()[$user['role'] ?? ''] ?? [], true)
            && self::projectAllowed($user, $projectId);
    }

    public static function require(string $permission, ?int $projectId = null): array
    {
        $user = Auth::requireLogin();
        $requiredPermission = self::permissionForRequest($permission);
        if (!self::can($user, $requiredPermission, $projectId)) {
            http_response_code(403);
            exit('Access denied.');
        }
        return $user;
    }

    /**
     * Keeps legacy entrypoints secure while their write permission differs from
     * the read permission used at the top of the same file.
     */
    public static function permissionForRequest(
        string $permission,
        ?string $scriptName = null,
        ?string $method = null
    ): string {
        $script = basename($scriptName ?? (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        $requestMethod = strtoupper($method ?? (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        if ($script === 'audit-logs.php' && $permission === 'settings.view') {
            return 'audit.view';
        }
        if ($script === 'settings.php' && $requestMethod === 'POST' && $permission === 'settings.view') {
            return 'settings.manage';
        }
        if ($script === 'api-clients.php' && $requestMethod === 'POST' && $permission === 'settings.view') {
            return 'api.manage';
        }
        return $permission;
    }

    public static function permissionKeys(): array
    {
        return self::PERMISSION_KEYS;
    }

    /** @return array<string,array<int,string>> */
    public static function roleDefinitions(): array
    {
        $configured = null;
        if (function_exists('setting')) {
            $configured = \setting('role_permissions', null);
        }
        if (is_string($configured)) {
            $configured = json_decode($configured, true);
        }
        if (!is_array($configured)) {
            return self::DEFAULT_ROLE_PERMISSIONS;
        }

        $definitions = [];
        foreach ($configured as $role => $permissions) {
            if (!is_string($role)
                || $role === 'super_admin'
                || !preg_match('/^[a-z][a-z0-9_]{1,29}$/', $role)
                || !is_array($permissions)
            ) {
                return self::DEFAULT_ROLE_PERMISSIONS;
            }
            $normalized = array_values(array_unique(array_intersect($permissions, self::PERMISSION_KEYS)));
            sort($normalized);
            $definitions[$role] = $normalized;
        }

        return $definitions !== [] ? $definitions : self::DEFAULT_ROLE_PERMISSIONS;
    }

    /** @return array<int,string> */
    public static function roleNames(bool $includeSuperAdmin = true): array
    {
        $roles = array_keys(self::roleDefinitions());
        if ($includeSuperAdmin) {
            array_unshift($roles, 'super_admin');
        }
        return $roles;
    }

    public static function leastPrivilegedRole(): string
    {
        $definitions = self::roleDefinitions();
        if (isset($definitions['viewer'])) {
            return 'viewer';
        }
        uasort($definitions, static fn (array $left, array $right): int => count($left) <=> count($right));
        return (string) array_key_first($definitions);
    }

    public static function allowedProjectIds(array $user): ?array
    {
        if (self::isSuperAdmin($user) || ($user['project_access_mode'] ?? 'all') === 'all') {
            return null;
        }

        $decoded = json_decode((string) ($user['project_ids_json'] ?? '[]'), true);
        if (!is_array($decoded)) {
            return [];
        }

        return self::normalizeProjectIds($decoded);
    }

    public static function allowedApiClientProjectIds(array $client): ?array
    {
        $raw = $client['project_ids_json'] ?? null;
        if ($raw === null || $raw === '') {
            return null;
        }

        $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            return [];
        }
        if ($decoded === []) {
            return null;
        }
        if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
            return [];
        }

        $ids = [];
        foreach ($decoded as $id) {
            if (is_int($id) && $id > 0) {
                $ids[] = $id;
                continue;
            }
            if (is_string($id) && ctype_digit($id) && (int) $id > 0) {
                $ids[] = (int) $id;
                continue;
            }
            return [];
        }

        return self::normalizeProjectIds($ids);
    }

    /** @return array{0:string,1:array<int,int>} */
    public static function projectScope(array $user, string $column): array
    {
        return self::scopeExpression(self::allowedProjectIds($user), $column);
    }

    /** @return array{0:string,1:array<int,int>} */
    public static function apiClientProjectScope(array $client, string $column): array
    {
        return self::scopeExpression(self::allowedApiClientProjectIds($client), $column);
    }

    public static function isSuperAdmin(array $user): bool
    {
        return ($user['role'] ?? '') === 'super_admin';
    }

    public static function mayAssignRole(array $actor, string $role): bool
    {
        if ($role === 'super_admin') {
            return self::isSuperAdmin($actor);
        }
        return in_array($role, self::roleNames(false), true);
    }

    public static function mayManageTarget(array $actor, array $target): bool
    {
        if (($target['role'] ?? '') === 'super_admin') {
            return self::isSuperAdmin($actor);
        }
        if (self::isSuperAdmin($actor)) {
            return true;
        }
        $actorProjects = self::allowedProjectIds($actor);
        if ($actorProjects === null) {
            return true;
        }
        $targetProjects = self::allowedProjectIds($target);
        return $targetProjects !== null && array_diff($targetProjects, $actorProjects) === [];
    }

    public static function mayAssignProjectAccess(array $actor, string $accessMode, array $projectIds): bool
    {
        if (!in_array($accessMode, ['all', 'selected'], true)) {
            return false;
        }

        $actorProjects = self::allowedProjectIds($actor);
        if ($actorProjects === null) {
            return true;
        }

        $projectIds = self::normalizeProjectIds($projectIds);
        return $accessMode === 'selected' && array_diff($projectIds, $actorProjects) === [];
    }

    public static function mayAccessApiClient(array $actor, array $client): bool
    {
        $actorProjects = self::allowedProjectIds($actor);
        if ($actorProjects === null) {
            return true;
        }

        $clientProjects = self::allowedApiClientProjectIds($client);
        return $clientProjects !== null
            && $clientProjects !== []
            && array_diff($clientProjects, $actorProjects) === [];
    }

    public static function mayViewAuditObject(
        array $actor,
        string $objectType,
        int|string|null $objectId,
        ?array $object = null
    ): bool {
        if (self::allowedProjectIds($actor) === null) {
            return true;
        }

        return match ($objectType) {
            'project' => self::projectAllowed($actor, (int) $objectId),
            'user' => $object !== null && self::mayManageTarget($actor, $object),
            'api_client' => $object !== null && self::mayAccessApiClient($actor, $object),
            default => false,
        };
    }

    public static function mayViewAuditActor(array $actor, string $actorType, ?array $actorRecord = null): bool
    {
        if (self::allowedProjectIds($actor) === null) {
            return true;
        }

        return match ($actorType) {
            'public' => true,
            'user' => $actorRecord !== null && self::mayManageTarget($actor, $actorRecord),
            'api_client' => $actorRecord !== null && self::mayAccessApiClient($actor, $actorRecord),
            default => false,
        };
    }

    public static function removesActiveSuperAdmin(array $target, string $newRole, string $newStatus): bool
    {
        return ($target['role'] ?? '') === 'super_admin'
            && ($target['status'] ?? '') === 'active'
            && ($newRole !== 'super_admin' || $newStatus !== 'active');
    }

    public static function projectAllowed(array $user, ?int $projectId): bool
    {
        if ($projectId === null) {
            return true;
        }
        if ($projectId < 1) {
            return false;
        }

        $allowed = self::allowedProjectIds($user);
        return $allowed === null || in_array($projectId, $allowed, true);
    }

    private static function normalizeProjectIds(array $projectIds): array
    {
        $ids = array_map('intval', $projectIds);
        $ids = array_filter($ids, static fn (int $id): bool => $id > 0);
        $ids = array_values(array_unique($ids));
        sort($ids);
        return $ids;
    }

    /** @return array{0:string,1:array<int,int>} */
    private static function scopeExpression(?array $ids, string $column): array
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/', $column)) {
            throw new InvalidArgumentException('Invalid project scope column.');
        }
        if ($ids === null) {
            return ['1=1', []];
        }
        if ($ids === []) {
            return ['1=0', []];
        }

        return [$column . ' IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids];
    }
}
