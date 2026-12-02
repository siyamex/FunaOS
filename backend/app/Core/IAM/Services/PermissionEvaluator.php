<?php

namespace App\Core\IAM\Services;

use App\Core\IAM\Models\Permission;
use App\Core\IAM\Models\Role;
use App\Core\IAM\Models\UserPermissionOverride;
use App\Core\IAM\Models\UserRoleAssignment;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Tenancy\Models\Company;
use App\Models\User;

/**
 * Resolves effective permissions with role inheritance, explicit user allow/deny
 * overrides, record-level scope precedence, and field-level visibility rules.
 */
final class PermissionEvaluator
{
    private const SCOPE_RANK = [
        'own' => 1,
        'department' => 2,
        'company' => 3,
        'all' => 4,
    ];

    public function __construct(private readonly ModuleRegistry $moduleRegistry)
    {
    }

    public function can(User $user, string $permissionKey, ?Company $company = null): bool
    {
        $resolved = $this->resolveFor($user, $company);

        return isset($resolved['permissions'][$permissionKey]);
    }

    public function scopeFor(User $user, string $permissionKey, ?Company $company = null): ?string
    {
        $resolved = $this->resolveFor($user, $company);

        return $resolved['permissions'][$permissionKey]['scope'] ?? null;
    }

    public function fieldRulesFor(User $user, string $permissionKey, ?Company $company = null): array
    {
        $resolved = $this->resolveFor($user, $company);

        return $resolved['permissions'][$permissionKey]['field_rules'] ?? ['hidden' => [], 'readonly' => []];
    }

    /**
     * Produces full effective permission map + inheritance sources for IAM & Simulator.
     */
    public function resolveFor(User $user, ?Company $company = null): array
    {
        $companyId = $company?->id ?? $user->default_company_id;

        $assignments = UserRoleAssignment::query()
            ->where('user_id', $user->id)
            ->where(function ($q) use ($companyId) {
                $q->whereNull('company_id');
                if ($companyId) {
                    $q->orWhere('company_id', $companyId);
                }
            })
            ->get();

        $effective = [];
        $roleTrace = [];

        foreach ($assignments as $assignment) {
            $role = Role::query()->withoutGlobalScopes()->find($assignment->role_id);
            if (! $role || $role->tenant_id !== $user->tenant_id) {
                continue;
            }

            $chain = $this->collectRoleChain($role);
            $roleTrace[] = [
                'assigned_role' => $role->slug,
                'scope_company_id' => $assignment->company_id,
                'inheritance_chain' => array_map(fn (Role $r) => $r->slug, $chain),
            ];

            foreach ($chain as $chainRole) {
                $perms = $chainRole->permissions()->get();
                foreach ($perms as $perm) {
                    $rawRules = $perm->pivot->field_rules ?? [];
                    $fieldRules = is_string($rawRules) ? (json_decode($rawRules, true) ?: []) : (array) $rawRules;

                    $this->mergePermission(
                        $effective,
                        $perm->key,
                        $perm->pivot->scope ?? 'company',
                        $fieldRules,
                        "role:{$chainRole->slug}",
                    );
                }
            }
        }

        // Apply overrides: tenant-wide first, then company-specific so company overrides win.
        $overrides = UserPermissionOverride::query()
            ->with('permission')
            ->where('user_id', $user->id)
            ->where(function ($q) use ($companyId) {
                $q->whereNull('company_id');
                if ($companyId) {
                    $q->orWhere('company_id', $companyId);
                }
            })
            ->orderByRaw('CASE WHEN company_id IS NULL THEN 0 ELSE 1 END')
            ->get();

        $overrideTrace = [];
        foreach ($overrides as $override) {
            if (! $override->permission) {
                continue;
            }
            $key = $override->permission->key;
            $overrideTrace[] = [
                'permission' => $key,
                'effect' => $override->effect,
                'scope' => $override->scope,
                'company_id' => $override->company_id,
                'reason' => $override->reason,
            ];

            if ($override->effect === 'deny') {
                unset($effective[$key]);
            } elseif ($override->effect === 'allow') {
                $this->mergePermission(
                    $effective,
                    $key,
                    $override->scope ?? 'company',
                    $override->field_rules ?? [],
                    'override:allow',
                );
            }
        }

        ksort($effective);

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'company' => $company ? [
                'id' => $company->id,
                'name' => $company->name,
                'code' => $company->code,
            ] : null,
            'roles' => $roleTrace,
            'overrides' => $overrideTrace,
            'permissions' => $effective,
            'permission_keys' => array_keys($effective),
        ];
    }

    /**
     * Simulates exact visibility and capabilities for a target user in a target company.
     */
    public function simulate(User $user, ?Company $company = null): array
    {
        $resolved = $this->resolveFor($user, $company);
        $allowedKeys = array_flip($resolved['permission_keys']);
        $allPermissions = Permission::query()->orderBy('key')->get();

        $catalog = $allPermissions->map(function (Permission $perm) use ($resolved) {
            $granted = $resolved['permissions'][$perm->key] ?? null;

            return [
                'key' => $perm->key,
                'module_slug' => $perm->module_slug,
                'resource' => $perm->resource,
                'action' => $perm->action,
                'description' => $perm->description,
                'allowed' => $granted !== null,
                'effective_scope' => $granted['scope'] ?? null,
                'field_rules' => $granted['field_rules'] ?? ['hidden' => [], 'readonly' => []],
                'sources' => $granted['sources'] ?? [],
            ];
        })->values()->all();

        $visibleNavigation = [];
        foreach ($this->moduleRegistry->enabledNavigationForTenant($user->tenant_id) as $nav) {
            if ($nav['permission'] === null || isset($allowedKeys[$nav['permission']])) {
                $visibleNavigation[] = $nav;
            }
        }

        return [
            ...$resolved,
            'catalog' => $catalog,
            'visible_navigation' => $visibleNavigation,
        ];
    }

    /**
     * @return list<Role> Ordered root-parent-first so child role permissions merge cleanly.
     */
    private function collectRoleChain(Role $role): array
    {
        $visited = [];
        $chain = [];
        $current = $role;

        while ($current !== null && ! isset($visited[$current->id])) {
            $visited[$current->id] = true;
            array_unshift($chain, $current);
            $current = $current->parent_role_id
                ? Role::query()->withoutGlobalScopes()->find($current->parent_role_id)
                : null;
        }

        return $chain;
    }

    private function mergePermission(
        array &$effective,
        string $key,
        string $scope,
        array $fieldRules,
        string $source,
    ): void {
        if (! isset($effective[$key])) {
            $effective[$key] = [
                'scope' => $scope,
                'field_rules' => [
                    'hidden' => array_values($fieldRules['hidden'] ?? []),
                    'readonly' => array_values($fieldRules['readonly'] ?? []),
                ],
                'sources' => [$source],
            ];

            return;
        }

        $currentRank = self::SCOPE_RANK[$effective[$key]['scope']] ?? 1;
        $incomingRank = self::SCOPE_RANK[$scope] ?? 1;
        if ($incomingRank > $currentRank) {
            $effective[$key]['scope'] = $scope;
        }

        // Intersection for restrictive field rules across multiple additive roles, or union when override sets explicit rules.
        if (str_starts_with($source, 'override:')) {
            $effective[$key]['field_rules'] = [
                'hidden' => array_values($fieldRules['hidden'] ?? []),
                'readonly' => array_values($fieldRules['readonly'] ?? []),
            ];
        } else {
            $effective[$key]['field_rules'] = [
                'hidden' => array_values(array_intersect(
                    $effective[$key]['field_rules']['hidden'],
                    $fieldRules['hidden'] ?? [],
                )),
                'readonly' => array_values(array_intersect(
                    $effective[$key]['field_rules']['readonly'],
                    $fieldRules['readonly'] ?? [],
                )),
            ];
        }

        if (! in_array($source, $effective[$key]['sources'], true)) {
            $effective[$key]['sources'][] = $source;
        }
    }
}
